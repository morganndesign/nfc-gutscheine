<?php

declare(strict_types=1);

namespace App\Services\Vouchers;

use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\RestaurantStatus;
use App\Enums\VoucherKind;
use App\Enums\VoucherStatus;
use App\Exceptions\Domain\GiftNotAMemberException;
use App\Exceptions\Domain\LoyaltyAlreadyMemberException;
use App\Exceptions\Domain\LoyaltyProgramUnavailableException;
use App\Exceptions\Domain\MediumNotRecognizedException;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Models\Voucher;
use App\Services\Audit\AuditLogger;
use App\Services\Loyalty\LoyaltyCardService;
use App\Services\Loyalty\OneCard;
use App\Services\Media\PrintableQrService;
use App\Support\Actor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Gift links (decision 2026-12-20): a digital voucher's printable QR also works as a link, `…/gift#GCPV1.…`. The
 * secret stays in the fragment, so it never reaches a server log. Whoever opens it sees the gift and, where the
 * restaurant has one card for everything on, adds it to Wallet: they join (accepting the terms themselves, GDPR)
 * or, with an e-mail that already has the restaurant's card, the money goes onto that card. The paper QR then stops.
 *
 * Until it is added, the link is the voucher (like the printed QR): the till can scan it and take payment.
 */
final class GiftService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly LoyaltyCardService $cards,
        private readonly PrintableQrService $printables,
        private readonly AuditLogger $audit,
    ) {}

    /** The gift link of a printable QR payload. */
    public static function url(#[SensitiveParameter] string $payload): string
    {
        return config('giftcard.frontend_url').'/gift#'.$payload;
    }

    /**
     * What a printed QR carries: the gift link where the recipient can add the voucher to Wallet, else the bare
     * payload (exactly as before).
     */
    public function qrContent(Restaurant $restaurant, #[SensitiveParameter] string $payload): string
    {
        return $this->joinProgram($restaurant) !== null ? self::url($payload) : $payload;
    }

    /**
     * The program a gift's recipient joins to put it on their Wallet card, or null when gifts cannot go to Wallet
     * here (one card for everything off, vouchers or loyalty off, or no program open for joining).
     */
    public function joinProgram(Restaurant $restaurant): ?LoyaltyProgram
    {
        if ($restaurant->status !== RestaurantStatus::Active || ! OneCard::moneyEnabled($restaurant)) {
            return null;
        }

        /** @var LoyaltyProgram|null $program */
        $program = LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')
            ->where('restaurant_id', $restaurant->getKey())
            ->where('status', LoyaltyProgram::STATUS_ACTIVE)
            ->where('join_enabled', true)
            ->orderBy('created_at')->orderBy('id')
            ->first();

        return $program?->setRelation('restaurant', $restaurant);
    }

    /**
     * The gift behind a link, for its page.
     *
     * @return array{voucher: Voucher, restaurant: Restaurant, state: 'open'|'added'|'used'}
     */
    public function find(#[SensitiveParameter] string $token): array
    {
        $hash = PrintableQrService::hashOf(trim($token));
        /** @var Medium|null $medium */
        $medium = $hash === null ? null : Medium::query()->withoutGlobalScopes()
            ->where('secret_hash', $hash)->where('type', MediumType::PrintableQr->value)->first();
        /** @var Voucher|null $voucher */
        $voucher = $medium === null ? null : Voucher::query()->withoutGlobalScopes()->find($medium->voucher_id);
        /** @var Restaurant|null $restaurant */
        $restaurant = $voucher === null ? null : Restaurant::query()->with('settings')->find($voucher->restaurant_id);
        if ($medium === null || $voucher === null || $restaurant === null || $restaurant->status !== RestaurantStatus::Active) {
            throw new MediumNotRecognizedException;
        }

        $state = match (true) {
            $medium->status === MediumStatus::Active && self::usable($voucher) => 'open',
            $medium->status !== MediumStatus::Active && $medium->revoke_reason === 'moved_to_wallet' => 'added',
            // Replaced by a new QR, used up, blocked, refunded or expired: this link no longer carries money.
            default => 'used',
        };
        if ($state === 'used' && $medium->status !== MediumStatus::Active) {
            // A replaced link answers like an unknown one: it reveals nothing about the voucher.
            throw new MediumNotRecognizedException;
        }

        return ['voucher' => $voucher, 'restaurant' => $restaurant, 'state' => $state];
    }

    /**
     * Adds the gift to the recipient's Wallet card. A new member gets their card at once (`created` with the card
     * link's token); an address that already has the restaurant's card gets the money on it and a new link by
     * e-mail only (`added`), so whoever typed the address learns nothing about that card. With `$existingOnly`
     * ("I already have a card", only the e-mail typed) nobody joins: an address without a card is refused.
     *
     * @param  array{first_name?: string, last_name?: string|null, email: string, phone?: string|null, birthday?: string|null, marketing_consent?: bool}  $guest
     * @return array{status: 'created', token: string}|array{status: 'added'}
     */
    public function claim(Actor $actor, #[SensitiveParameter] string $token, array $guest, bool $existingOnly = false): array
    {
        ['voucher' => $voucher, 'restaurant' => $restaurant, 'state' => $state] = $this->find($token);
        $program = $this->joinProgram($restaurant);
        if ($program === null) {
            throw new LoyaltyProgramUnavailableException('This gift cannot be added to Wallet here. Show it at the restaurant.');
        }
        if ($state !== 'open') {
            throw new MediumNotRecognizedException;
        }
        if (! $program->ask_phone) {
            unset($guest['phone']);
        }
        if (! $program->ask_birthday) {
            unset($guest['birthday']);
        }
        $hash = (string) PrintableQrService::hashOf(trim($token));

        return $this->tenant->runAs($restaurant, fn (): array => DB::transaction(function () use ($actor, $voucher, $program, $guest, $hash, $existingOnly): array {
            $locked = $this->lockOpen($voucher, $hash);
            $home = $this->memberCard($guest['email']);
            $token = null;
            if ($home === null && ($existingOnly || ! isset($guest['first_name']))) {
                throw new GiftNotAMemberException;
            }
            if ($home === null) {
                try {
                    /** @var array{first_name: string, last_name?: string|null, email: string, phone?: string|null, birthday?: string|null, marketing_consent?: bool} $guest */
                    ['card' => $home, 'view_token' => $token] = $this->cards->enroll($actor, $program, $guest, 'gift');
                } catch (LoyaltyAlreadyMemberException) {
                    throw new MediumNotRecognizedException;
                }
            }
            $home = $this->addToCard($actor, $locked, $home, $token !== null);
            $this->cards->sendLink($actor, $home, $token);

            return $token !== null ? ['status' => 'created', 'token' => $token] : ['status' => 'added'];
        }));
    }

    /**
     * A gift e-mailed to an address that already has the restaurant's card (live test 2026-12-21): the money goes
     * straight onto that card, nobody has to open a link. The guest accepted the terms when they joined. Returns
     * the card and a fresh link to it, or null when the address has no card here (then the e-mail carries the link).
     *
     * @return array{card: LoyaltyCard, token: string}|null
     */
    public function deliverToMember(Actor $actor, Voucher $voucher, #[SensitiveParameter] string $payload, string $email): ?array
    {
        /** @var Restaurant $restaurant */
        $restaurant = Restaurant::query()->with('settings')->findOrFail($voucher->restaurant_id);
        if ($this->joinProgram($restaurant) === null) {
            return null;
        }
        $hash = PrintableQrService::hashOf(trim($payload));
        if ($hash === null) {
            return null;
        }

        return $this->tenant->runAs($restaurant, fn (): ?array => DB::transaction(function () use ($actor, $voucher, $hash, $email): ?array {
            $home = $this->memberCard($email);
            if ($home === null) {
                return null;
            }
            $locked = $this->lockOpen($voucher, $hash);
            $home = $this->addToCard($actor, $locked, $home, false);

            return ['card' => $home, 'token' => $this->cards->renewViewToken($actor, $home)];
        }));
    }

    /** The restaurant's card of the guest with this e-mail (the oldest), or null. Run as the restaurant. */
    private function memberCard(string $email): ?LoyaltyCard
    {
        $email = mb_strtolower(trim($email));

        /** @var LoyaltyCard|null */
        return LoyaltyCard::query()
            ->whereHas('customer', static fn ($q) => $q->whereNull('anonymized_at')->whereRaw('LOWER(email) = ?', [$email]))
            ->orderBy('created_at')->orderBy('id')->first();
    }

    /** The voucher, locked, while its gift link still carries the money. */
    private function lockOpen(Voucher $voucher, string $hash): Voucher
    {
        /** @var Voucher $locked */
        $locked = Voucher::query()->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
        $live = Medium::query()->where('voucher_id', $locked->getKey())->where('secret_hash', $hash)
            ->where('type', MediumType::PrintableQr->value)->where('status', MediumStatus::Active->value)->exists();
        if (! $live || ! self::usable($locked)) {
            // Added or paid at the same moment by someone else.
            throw new MediumNotRecognizedException;
        }

        return $locked;
    }

    /** Moves the voucher onto the guest's one card (joining all programs); returns the card that holds it. */
    private function addToCard(Actor $actor, Voucher $locked, LoyaltyCard $home, bool $newMember): LoyaltyCard
    {
        $this->cards->joinAllPrograms($actor, $home, 'gift');
        $home = OneCard::siblings($home)->first() ?? $home;

        $this->printables->putOnWalletCard($actor, $locked, (string) $home->getKey(), 'gift_added');
        if ($locked->customer_id === null) {
            $locked->customer_id = $home->customer_id;
            $locked->save();
        }
        $this->audit->log('voucher.gift_added', $actor, $locked, null, [
            'loyalty_card_id' => $home->getKey(),
            'balance' => $locked->balance,
            'new_member' => $newMember,
        ]);

        return $home;
    }

    private static function usable(Voucher $voucher): bool
    {
        return $voucher->kind === VoucherKind::Digital
            && $voucher->status === VoucherStatus::Active
            && $voucher->balance > 0
            && ! $voucher->isExpiredByDate();
    }
}
