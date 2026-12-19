<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\LoyaltyProgramType;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Restaurant;
use App\Services\Loyalty\OneCard;
use App\Support\Money;

/**
 * What a Wallet pass shows extra with one card for everything (decision 2026-12-18): the money on the card and the
 * guest's other programs, each with its count ("3 / 8", "240 Punkte"). Null when the restaurant has it off.
 */
final readonly class OneCardPass
{
    /**
     * @param  string|null  $money  The balance, formatted ("35,00 €"); null when the restaurant has no vouchers
     * @param  list<array{name: string, progress: string}>  $programs  The guest's other open programs, oldest first
     * @param  string|null  $mainNumber  The number of the guest's main (first) card when this pass is another one: it
     *                                   shows the same and can be deleted
     */
    private function __construct(
        public ?string $money,
        public array $programs,
        public ?string $mainNumber = null,
    ) {}

    public static function for(LoyaltyCard $card, Restaurant $restaurant, string $locale): ?self
    {
        if (! OneCard::enabled($restaurant)) {
            return null;
        }
        $programs = [];
        $siblings = OneCard::siblings($card, true);
        $main = $siblings->first();
        foreach ($siblings as $other) {
            // The pass's own card, and the program it shows in its place when its own was archived.
            if ($other->getKey() === $card->getKey() || $other->program_id === $card->program_id) {
                continue;
            }
            /** @var LoyaltyProgram|null $program */
            $program = LoyaltyProgram::query()->withoutGlobalScopes()->find($other->program_id);
            if ($program === null || ! $program->isActive()) {
                continue;
            }
            $programs[] = [
                'name' => $program->name,
                'progress' => $program->type === LoyaltyProgramType::Stamps
                    ? $other->balance.' / '.(int) $program->stamps_required
                    : $other->balance.' '.AppleWalletPassBuilder::text($locale, 'points'),
            ];
        }
        $money = OneCard::moneyEnabled($restaurant)
            ? Money::format(OneCard::balance($card, true), $restaurant->currency, self::moneyLocale($restaurant, $locale))
            : null;

        return new self($money, $programs, $main !== null && $main->getKey() !== $card->getKey() ? $main->number : null);
    }

    private static function moneyLocale(Restaurant $restaurant, string $language): string
    {
        $locale = (string) $restaurant->locale;

        return str_contains($locale, '-') || str_contains($locale, '_') ? $locale : $language.'-AT';
    }
}
