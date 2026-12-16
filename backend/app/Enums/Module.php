<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A product module (decision 2026-12-16). Each is switched on or off for the whole platform by the platform
 * administrator, and per restaurant within what the platform offers. Switching off hides and refuses the
 * module; it never deletes data.
 */
enum Module: string
{
    /** Gift vouchers: sale, printable QR, redemption, reloads, online shop, POS partners. */
    case Vouchers = 'vouchers';
    /** Physical NFC gift cards (NTAG 424 DNA): stock, orders, card taps. */
    case Cards = 'cards';
    /** Loyalty cards in Apple and Google Wallet (stamps and points). */
    case Loyalty = 'loyalty';

    public function platformSettingKey(): string
    {
        return 'modules.'.$this->value;
    }

    public function restaurantColumn(): string
    {
        return 'module_'.$this->value;
    }

    /** Whether a new restaurant gets the module when the platform offers it. */
    public function defaultForRestaurant(): bool
    {
        return $this !== self::Loyalty;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
