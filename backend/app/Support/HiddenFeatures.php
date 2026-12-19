<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SystemSetting;

/**
 * Dashboard features left over from the voucher-only system that the platform administrator can hide (decision
 * 2026-12-19). Hiding only removes the entry from the dashboard menu and settings; the feature, its API and its data
 * stay, and one switch in Admin → System settings brings it back. Setting `hidden.<feature>` = true hides it.
 */
final class HiddenFeatures
{
    /** Online voucher shop (Stripe), settings tab. */
    public const ONLINE_SHOP = 'online_shop';

    /** POS systems settings tab and the platform's POS partners. */
    public const POS = 'pos';

    /** Daily voucher cash-up page. */
    public const CASH_UP = 'cash_up';

    /** Browser till for redeeming vouchers (/waiter). */
    public const WEB_TILL = 'web_till';

    /** API tokens settings tab. */
    public const API = 'api';

    /** Physical NFC cards and card batches. */
    public const NFC_CARDS = 'nfc_cards';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::ONLINE_SHOP, self::POS, self::CASH_UP, self::WEB_TILL, self::API, self::NFC_CARDS];
    }

    public static function settingKey(string $feature): string
    {
        return 'hidden.'.$feature;
    }

    /** @return list<string> the features hidden right now */
    public static function hidden(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (string $f): bool => filter_var(SystemSetting::get(self::settingKey($f), false), FILTER_VALIDATE_BOOLEAN),
        ));
    }
}
