<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Enums\LoyaltyCardStatus;
use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Requests\Loyalty\AdjustRequest;
use App\Http\Requests\Loyalty\EnrollRequest;
use App\Http\Requests\OptionalReasonRequest;
use App\Http\Resources\LoyaltyCardResource;
use App\Http\Resources\LoyaltyEventResource;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Models\LoyaltyProgram;
use App\Services\Loyalty\LoyaltyCardService;
use App\Services\Loyalty\LoyaltyLedger;
use App\Services\Loyalty\OneCard;
use App\Services\Modules\ModuleService;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/** Member cards for staff: list, detail with history, enrolling a guest, corrections, blocking. */
final class LoyaltyCardController extends Controller
{
    public function __construct(
        private readonly LoyaltyCardService $cards,
        private readonly LoyaltyLedger $ledger,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'program_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'in:active,blocked'],
        ]);

        // One card for everything: one row per guest (their first card stands for all), unless one program is picked.
        $oneCard = OneCard::enabled($this->tenant()->require()) && ! $request->filled('program_id');

        $cards = LoyaltyCard::query()
            ->with(['program', 'customer'])
            ->when($oneCard, static fn ($q) => $q->whereNotExists(static function ($older): void {
                $older->selectRaw('1')->from('loyalty_cards as older')
                    ->whereColumn('older.restaurant_id', 'loyalty_cards.restaurant_id')
                    ->whereColumn('older.customer_id', 'loyalty_cards.customer_id')
                    ->where(static function ($q): void {
                        $q->whereColumn('older.created_at', '<', 'loyalty_cards.created_at')
                            ->orWhere(static function ($q): void {
                                $q->whereColumn('older.created_at', '=', 'loyalty_cards.created_at')->whereColumn('older.id', '<', 'loyalty_cards.id');
                            });
                    });
            }))
            ->search($request->string('search')->toString() ?: null)
            ->when($request->filled('program_id'), static fn ($q) => $q->where('program_id', $request->string('program_id')->toString()))
            ->when($request->filled('status'), static fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->orderByDesc('last_visit_at')
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request))
            ->withQueryString();

        if ($oneCard) {
            $money = app(ModuleService::class)->enabled(Module::Vouchers, $this->tenant()->require());
            foreach ($cards->items() as $card) {
                /** @var LoyaltyCard $card */
                $siblings = OneCard::siblings($card, true)->each(static fn (LoyaltyCard $c): LoyaltyCard => $c->load('program'));
                $card->setRelation('oneCardSummary', [
                    'programs' => $siblings->filter(static fn (LoyaltyCard $c): bool => $c->program->isActive())->map(static fn (LoyaltyCard $c): array => [
                        'card_id' => $c->id,
                        'name' => $c->program->name,
                        'type' => $c->program->type->value,
                        'color' => $c->program->color,
                        'stamps_required' => $c->program->stamps_required,
                        'balance' => $c->balance,
                    ])->values()->all(),
                    'money' => $money ? OneCard::balance($card, true) : null,
                    'visits' => (int) $siblings->sum('visits'),
                    'last_visit_at' => self::latest($siblings->map(static fn (LoyaltyCard $c): ?Carbon => $c->last_visit_at)->all()),
                ]);
            }
        }

        return LoyaltyCardResource::collection($cards);
    }

    public function show(LoyaltyCard $loyaltyCard): JsonResponse
    {
        $loyaltyCard->load(['program.rewards', 'customer']);
        $events = LoyaltyEvent::query()->with('user')->where('card_id', $loyaltyCard->getKey())
            ->orderByDesc('created_at')->orderByDesc('chain_seq')->limit(200)->get();

        return response()->json([
            'data' => LoyaltyCardResource::make($loyaltyCard)->resolve(),
            'events' => LoyaltyEventResource::collection($events)->resolve(),
        ]);
    }

    /** Staff enrol a guest (e.g. at the till); the guest gets the link to their card by e-mail. */
    public function store(EnrollRequest $request): JsonResponse
    {
        /** @var array{program_id: string, first_name: string, last_name?: string|null, email: string, phone?: string|null, birthday?: string|null, marketing_consent?: bool} $data */
        $data = $request->validated();
        /** @var LoyaltyProgram $program */
        $program = LoyaltyProgram::query()->findOrFail($data['program_id']);
        $actor = Actor::fromRequest($request);

        ['card' => $card, 'view_token' => $token] = $this->cards->enroll($actor, $program, $data, 'staff');
        $this->cards->sendLink($actor, $card, $token);

        return LoyaltyCardResource::make($card->load('program.rewards'))->response()->setStatusCode(201);
    }

    public function adjust(AdjustRequest $request, LoyaltyCard $loyaltyCard): JsonResponse
    {
        $event = $this->ledger->adjust(
            Actor::fromRequest($request),
            $loyaltyCard->load('program'),
            $request->integer('amount'),
            $request->string('reason')->toString(),
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
        );

        return $this->eventResponse($event);
    }

    public function block(OptionalReasonRequest $request, LoyaltyCard $loyaltyCard): LoyaltyCardResource
    {
        $reason = $request->string('reason')->toString() ?: null;

        return LoyaltyCardResource::make($this->cards->setStatus(Actor::fromRequest($request), $loyaltyCard, LoyaltyCardStatus::Blocked, $reason)->load(['program', 'customer']));
    }

    public function unblock(OptionalReasonRequest $request, LoyaltyCard $loyaltyCard): LoyaltyCardResource
    {
        $reason = $request->string('reason')->toString() ?: null;

        return LoyaltyCardResource::make($this->cards->setStatus(Actor::fromRequest($request), $loyaltyCard, LoyaltyCardStatus::Active, $reason)->load(['program', 'customer']));
    }

    /** E-mails the guest a new link to their card (the previous link stops working). */
    public function sendLink(Request $request, LoyaltyCard $loyaltyCard): JsonResponse
    {
        $this->cards->sendLink(Actor::fromRequest($request), $loyaltyCard);

        return response()->json(['message' => 'Sent.'], 202);
    }

    private function eventResponse(LoyaltyEvent $event): JsonResponse
    {
        /** @var LoyaltyCard $card */
        $card = LoyaltyCard::query()->with(['program.rewards', 'customer'])->findOrFail($event->card_id);

        return response()->json([
            'data' => LoyaltyEventResource::make($event)->resolve(),
            'card' => LoyaltyCardResource::make($card)->resolve(),
        ]);
    }

    /** @param  array<int, Carbon|null>  $dates */
    private static function latest(array $dates): ?string
    {
        $latest = null;
        foreach ($dates as $date) {
            if ($date !== null && ($latest === null || $date->greaterThan($latest))) {
                $latest = $date;
            }
        }

        return $latest?->toIso8601String();
    }
}
