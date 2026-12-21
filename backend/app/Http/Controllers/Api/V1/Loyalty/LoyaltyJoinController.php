<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Enums\LoyaltyProgramType;
use App\Enums\Module;
use App\Enums\RestaurantStatus;
use App\Exceptions\Domain\LoyaltyAlreadyMemberException;
use App\Exceptions\Domain\LoyaltyProgramUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Loyalty\EnrollRequest;
use App\Http\Requests\Loyalty\GiftClaimRequest;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramImage;
use App\Models\LoyaltyReward;
use App\Models\Restaurant;
use App\Models\RestaurantLogo;
use App\Services\Loyalty\LoyaltyCardService;
use App\Services\Loyalty\OneCard;
use App\Services\Loyalty\StampDates;
use App\Services\Modules\ModuleService;
use App\Services\Vouchers\GiftService;
use App\Services\Vouchers\QrCodeService;
use App\Services\Wallet\AppleWalletCredentials;
use App\Services\Wallet\AppleWalletPassBuilder;
use App\Services\Wallet\GoogleWalletCredentials;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * The public side of loyalty: a program's join page (/l/{code}), joining, and the guest's own card page. No sign-in.
 * The guest's card link is the credential for the card page; it is sent in the request body, never in a URL.
 */
final class LoyaltyJoinController extends Controller
{
    public function __construct(
        private readonly LoyaltyCardService $cards,
        private readonly ModuleService $modules,
        private readonly GiftService $gifts,
    ) {}

    public function show(string $code): JsonResponse
    {
        $program = $this->open($code);

        return response()->json(['data' => $this->programView($program)])->header('Cache-Control', 'public, max-age=60');
    }

    public function logo(string $code): Response
    {
        $program = $this->open($code);
        // The program's own logo (Wallet design), else the restaurant's.
        $own = LoyaltyProgramImage::query()->where('program_id', $program->getKey())->where('kind', 'logo')->first();
        $logo = $own ?? RestaurantLogo::query()->whereKey($program->restaurant_id)->first();
        abort_if($logo === null, 404);

        return response((string) base64_decode($logo->data, true), 200, [
            'Content-Type' => $logo->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /**
     * A new member gets their card at once (201 with the card link's token) and by e-mail. An address that already
     * has a card gets a new link by e-mail only (202): whoever typed it learns nothing about that card.
     */
    public function join(EnrollRequest $request, string $code): JsonResponse
    {
        $program = $this->open($code);
        /** @var array{first_name: string, last_name?: string|null, email: string, phone?: string|null, birthday?: string|null, marketing_consent?: bool} $guest */
        $guest = $request->safe()->except(['accept_terms']);
        if (! $program->ask_phone) {
            unset($guest['phone']);
        }
        if (! $program->ask_birthday) {
            unset($guest['birthday']);
        }
        $actor = Actor::fromRequest($request);

        return $this->tenant()->runAs($program->restaurant, function () use ($actor, $program, $guest): JsonResponse {
            // One card for everything: a guest who already has the restaurant's card keeps that one card (it carries
            // every program); they get its link again instead of a second card.
            if (OneCard::enabled($program->restaurant)) {
                /** @var LoyaltyCard|null $home */
                $home = LoyaltyCard::query()
                    ->whereHas('customer', static fn ($q) => $q->whereNull('anonymized_at')->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($guest['email']))]))
                    ->orderBy('created_at')->orderBy('id')->first();
                if ($home !== null) {
                    $this->cards->joinAllPrograms($actor, $home, 'join_page');
                    $this->cards->sendLink($actor, $home);

                    return response()->json(['data' => ['status' => 'link_sent']], 202)->header('Cache-Control', 'no-store');
                }
            }
            try {
                ['card' => $card, 'view_token' => $token] = $this->cards->enroll($actor, $program, $guest, 'join_page');
            } catch (LoyaltyAlreadyMemberException) {
                /** @var LoyaltyCard|null $existing */
                $existing = LoyaltyCard::query()->where('program_id', $program->getKey())
                    ->whereHas('customer', static fn ($q) => $q->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($guest['email']))]))
                    ->first();
                if ($existing !== null) {
                    $this->cards->sendLink($actor, $existing);
                }

                return response()->json(['data' => ['status' => 'link_sent']], 202)->header('Cache-Control', 'no-store');
            }
            $this->cards->joinAllPrograms($actor, $card, 'join_page');
            $this->cards->sendLink($actor, $card, $token);

            return response()->json(['data' => ['status' => 'created', 'token' => $token]], 201)->header('Cache-Control', 'no-store');
        });
    }

    /** The guest's card page: `{token}` from their link. */
    public function card(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:100']]);
        $card = $this->cards->findByViewToken($request->string('token')->toString());
        $restaurant = $card === null ? null : Restaurant::query()->with('settings')->find($card->restaurant_id);
        if ($card === null || $restaurant === null || $restaurant->status !== RestaurantStatus::Active || ! $this->modules->enabled(Module::Loyalty, $restaurant)) {
            throw new LoyaltyProgramUnavailableException('This card link is not valid.');
        }

        /** @var LoyaltyProgram $program */
        $program = LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')->findOrFail($card->program_id);
        $card->setRelation('program', $program);

        return response()->json(['data' => [
            'program' => $this->programView($program),
            'card' => [
                'number' => $card->number,
                'status' => $card->status->value,
                'balance' => $card->balance,
                'visits' => $card->visits,
                // The day each stamp now on the card was given, oldest first (shown under the circles).
                'stamp_dates' => $program->type === LoyaltyProgramType::Stamps
                    ? array_map(static fn (Carbon $d): string => $d->toDateString(), StampDates::for($card, min($card->balance, (int) $program->stamps_required), (string) $restaurant->timezone))
                    : [],
                'qr' => $card->qr_secret,
                'qr_svg' => app(QrCodeService::class)->svg($card->qr_secret, 280),
                'first_name' => $card->customer()->withoutGlobalScopes()->value('first_name'),
                'message' => $card->message,
                'message_at' => $card->message_at?->toIso8601String(),
            ],
            'wallet' => ['apple' => app(AppleWalletCredentials::class)->configured(), 'google' => app(GoogleWalletCredentials::class)->configured()],
            'one_card' => $this->tenant()->runAs($restaurant, fn (): ?array => $this->oneCardView($card, $restaurant)),
        ]])->header('Cache-Control', 'no-store');
    }

    /**
     * A gift link's page (decision 2026-12-20): the gift and, where it can go to Wallet, the program to join. The
     * link's secret travels in the body, never in a URL.
     */
    public function gift(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:200']]);
        ['voucher' => $voucher, 'restaurant' => $restaurant, 'state' => $state] = $this->gifts->find($request->string('token')->toString());
        $program = $state === 'open' ? $this->gifts->joinProgram($restaurant) : null;

        return response()->json(['data' => [
            'state' => $state,
            'restaurant' => ['name' => $restaurant->name, 'locale' => substr($restaurant->locale, 0, 2), 'website' => $restaurant->website],
            'gift' => $state === 'open' ? [
                'balance' => $voucher->balance,
                'currency' => $voucher->currency,
                'expires_at' => $voucher->expires_at?->toIso8601String(),
                'recipient_name' => $voucher->recipient_name,
                'gift_message' => $voucher->gift_message,
            ] : null,
            'program' => $program !== null ? $this->programView($program) : null,
        ]])->header('Cache-Control', 'no-store');
    }

    /** The recipient adds the gift to Wallet: 201 with the new card's token, or 202 when it went onto their card. */
    public function claimGift(GiftClaimRequest $request): JsonResponse
    {
        $existing = $request->boolean('existing');
        /** @var array{first_name?: string, last_name?: string|null, email: string, phone?: string|null, birthday?: string|null, marketing_consent?: bool} $guest */
        $guest = $existing
            ? ['email' => (string) $request->validated('email')]
            : $request->safe()->except(['accept_terms', 'token', 'existing']);
        $result = $this->gifts->claim(Actor::fromRequest($request), $request->string('token')->toString(), $guest, $existing);

        return response()->json(['data' => $result], $result['status'] === 'created' ? 201 : 202)->header('Cache-Control', 'no-store');
    }

    /**
     * One card for everything, for the guest: their other programs and the money on the card. Null when off.
     *
     * @return array<string, mixed>|null
     */
    private function oneCardView(LoyaltyCard $card, Restaurant $restaurant): ?array
    {
        if (! OneCard::enabled($restaurant)) {
            return null;
        }
        $others = OneCard::siblings($card, true)
            ->reject(static fn (LoyaltyCard $c): bool => $c->getKey() === $card->getKey())
            ->map(static function (LoyaltyCard $c): ?array {
                /** @var LoyaltyProgram|null $p */
                $p = LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')->find($c->program_id);
                if ($p === null || ! $p->isActive()) {
                    return null;
                }

                return [
                    'name' => $p->name,
                    'type' => $p->type->value,
                    'color' => $p->color,
                    'stamps_required' => $p->stamps_required,
                    'balance' => $c->balance,
                    'status' => $c->status->value,
                    'rewards' => $p->rewards->where('active', true)->sortBy('cost')->values()
                        ->map(static fn (LoyaltyReward $r): array => ['name' => $r->name, 'cost' => $r->cost])->all(),
                ];
            })->filter()->values()->all();
        $money = $this->modules->enabled(Module::Vouchers, $restaurant);

        return [
            'programs' => $others,
            'money' => $money ? ['balance' => OneCard::balance($card, true), 'currency' => $restaurant->currency] : null,
        ];
    }

    private function open(string $code): LoyaltyProgram
    {
        /** @var LoyaltyProgram|null $program */
        $program = preg_match('/^[a-z0-9]{6,16}$/', $code) === 1
            ? LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')->where('join_code', $code)->first()
            : null;
        $restaurant = $program === null ? null : Restaurant::query()->with('settings')->find($program->restaurant_id);
        if ($program === null || $restaurant === null || ! $program->isActive() || ! $program->join_enabled
            || $restaurant->status !== RestaurantStatus::Active || ! $this->modules->enabled(Module::Loyalty, $restaurant)) {
            throw new LoyaltyProgramUnavailableException;
        }

        return $program->setRelation('restaurant', $restaurant);
    }

    /** @return array<string, mixed> */
    private function programView(LoyaltyProgram $program): array
    {
        /** @var Restaurant $restaurant */
        $restaurant = $program->relationLoaded('restaurant') ? $program->restaurant : Restaurant::query()->with('settings')->findOrFail($program->restaurant_id);

        return [
            'restaurant' => [
                'name' => $restaurant->name,
                'locale' => substr($restaurant->locale, 0, 2),
                'website' => $restaurant->website,
                'logo_url' => ($program->logo_version ?? $restaurant->settings->logo_version) !== null
                    ? '/api/v1/loyalty-join/'.$program->join_code.'/logo?v='.substr((string) ($program->logo_version ?? $restaurant->settings->logo_version), 0, 16)
                    : null,
            ],
            'currency' => $restaurant->currency,
            'type' => $program->type->value,
            'name' => $program->name,
            'description' => $program->description,
            'stamps_required' => $program->stamps_required,
            'points_per_unit' => $program->points_per_unit,
            'welcome_bonus' => $program->welcome_bonus,
            'color' => $program->color,
            'ask_phone' => $program->ask_phone,
            'ask_birthday' => $program->ask_birthday,
            'terms' => $program->terms,
            // Menu, Google review and social media: buttons on the guest's card page (also on the pass's back).
            'links' => collect(AppleWalletPassBuilder::links($program))->map(static fn (string $url, string $kind): array => ['kind' => $kind, 'url' => $url])->values()->all(),
            'join_open' => $program->isActive() && $program->join_enabled,
            'rewards' => $program->rewards->where('active', true)->sortBy('cost')->values()
                ->map(static fn (LoyaltyReward $r): array => ['name' => $r->name, 'description' => $r->description, 'cost' => $r->cost])->all(),
        ];
    }
}
