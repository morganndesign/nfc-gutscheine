<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Enums\LoyaltyCardStatus;
use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\Module;
use App\Enums\VoucherStatus;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Models\Voucher;
use App\Services\Modules\ModuleService;
use Illuminate\Support\Collection;

/**
 * One card for everything (decision 2026-12-18, a trial behind the restaurant's `one_card` switch): a guest's cards
 * of all the restaurant's programs and the vouchers they carry show as one Wallet card, behind one QR.
 *
 * Read-only helpers without dependencies, so the Wallet code can ask them cheaply. Off, every helper answers as if
 * the card stood alone: exactly how cards worked before.
 */
final class OneCard
{
    /** The restaurant put money and all its programs on one card (and loyalty is on). */
    public static function enabled(Restaurant|string|null $restaurant): bool
    {
        if (is_string($restaurant)) {
            $restaurant = Restaurant::query()->with('settings')->find($restaurant);
        }
        if ($restaurant === null) {
            return false;
        }
        $settings = $restaurant->relationLoaded('settings') ? $restaurant->settings : $restaurant->settings()->first();

        return $settings !== null && (bool) $settings->one_card && app(ModuleService::class)->enabled(Module::Loyalty, $restaurant);
    }

    /** Money on the card: one card is on and the restaurant sells vouchers. */
    public static function moneyEnabled(Restaurant $restaurant): bool
    {
        return self::enabled($restaurant) && app(ModuleService::class)->enabled(Module::Vouchers, $restaurant);
    }

    /**
     * What a Wallet pass shows for `$card`: the card itself, or, with one card on and the card's own program archived,
     * a copy carrying the program and count of the guest's first card in an active program (person, 2026-12-19:
     * an archived program must drop off the card). The copy keeps the card's id, number and QR, so the pass stays
     * the same pass and its QR still finds the guest; it is never saved.
     */
    public static function shown(LoyaltyCard $card): LoyaltyCard
    {
        $own = LoyaltyProgram::query()->withoutGlobalScopes()->find($card->program_id);
        if ($own === null || $own->isActive() || ! self::enabled($card->restaurant_id)) {
            return $card;
        }
        $active = LoyaltyProgram::query()->withoutGlobalScopes()->where('restaurant_id', $card->restaurant_id)
            ->where('status', LoyaltyProgram::STATUS_ACTIVE)->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();
        $other = self::siblings($card, true)->first(static fn (LoyaltyCard $c): bool => in_array((string) $c->program_id, $active, true));
        if ($other === null) {
            return $card;
        }
        $copy = clone $card;
        $copy->program_id = $other->program_id;
        $copy->balance = $other->balance;

        return $copy;
    }

    /**
     * The guest's cards in this restaurant, oldest first (the first is the "home" card that carries new vouchers).
     * Off: the card alone.
     *
     * @return Collection<int, LoyaltyCard>
     */
    public static function siblings(LoyaltyCard $card, ?bool $enabled = null): Collection
    {
        if (! ($enabled ?? self::enabled($card->restaurant_id))) {
            return collect([$card]);
        }

        /** @var Collection<int, LoyaltyCard> */
        return LoyaltyCard::query()->withoutGlobalScopes()
            ->where('restaurant_id', $card->restaurant_id)
            ->where('customer_id', $card->customer_id)
            ->orderBy('created_at')->orderBy('id')
            ->get();
    }

    /** @return list<string> */
    public static function siblingIds(LoyaltyCard $card): array
    {
        return array_values(self::siblings($card)->map(static fn (LoyaltyCard $c): string => (string) $c->getKey())->all());
    }

    /**
     * The vouchers carried by the guest's cards (active `wallet` media), the one that runs out first first: that is
     * the order money is taken in. With `$spendableOnly`, only active vouchers with a balance.
     *
     * @return Collection<int, Voucher>
     */
    public static function vouchers(LoyaltyCard $card, bool $spendableOnly = false, ?bool $enabled = null): Collection
    {
        $cardIds = self::siblings($card, $enabled)->map(static fn (LoyaltyCard $c): string => (string) $c->getKey())->all();
        $voucherIds = Medium::query()->withoutGlobalScopes()
            ->where('type', MediumType::Wallet->value)
            ->where('status', MediumStatus::Active->value)
            ->whereIn('loyalty_card_id', $cardIds)
            ->pluck('voucher_id');

        $query = Voucher::query()->withoutGlobalScopes()->whereIn('id', $voucherIds);
        if ($spendableOnly) {
            $query->where('status', VoucherStatus::Active->value)->where('balance', '>', 0);
        }

        /** @var Collection<int, Voucher> */
        return $query->get()
            ->sortBy(static fn (Voucher $v): string => ($v->expires_at?->format('Y-m-d H:i:s') ?? '9999-12-31 23:59:59').'|'.$v->created_at->format('Y-m-d H:i:s.u').'|'.$v->id)
            ->values();
    }

    /** The money the guest can spend with the card now (minor units). */
    public static function balance(LoyaltyCard $card, ?bool $enabled = null): int
    {
        return (int) self::vouchers($card, true, $enabled)->sum('balance');
    }

    /** The card is usable for money and stamps: not blocked. A blocked card stops all of the guest's cards behind it. */
    public static function usable(LoyaltyCard $card): bool
    {
        return $card->status === LoyaltyCardStatus::Active;
    }
}
