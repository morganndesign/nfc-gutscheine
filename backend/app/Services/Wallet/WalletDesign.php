<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramImage;
use App\Models\Restaurant;
use App\Models\RestaurantLogo;

/**
 * How a program's Wallet pass looks, as the restaurant set it in the dashboard: background, text and stamp colours,
 * the logo (the program's own, else the restaurant's), an optional strip picture behind the stamps and an optional
 * stamp icon, and the icon for the lock screen (the program's own, else the logo, else the GiftCard Pro app icon).
 * `version` changes whenever any of it does, so the picture URLs Google caches change with it.
 */
final class WalletDesign
{
    public function __construct(
        public readonly string $background,
        public readonly string $foreground,
        public readonly string $stampColor,
        public readonly bool $showName,
        public readonly int $logoScale,
        public readonly int $stripPosition,
        public readonly ?string $logo,
        public readonly ?string $strip,
        public readonly ?string $stamp,
        public readonly ?string $icon,
        public readonly string $version,
    ) {}

    /** The GiftCard Pro app icon: the lock screen icon of a program without an icon or logo of its own. */
    public static function appIcon(): ?string
    {
        $bytes = @file_get_contents(resource_path('wallet/app-icon.png'));

        return is_string($bytes) && $bytes !== '' ? $bytes : null;
    }

    public static function for(LoyaltyProgram $program, ?Restaurant $restaurant = null): self
    {
        $restaurant ??= Restaurant::query()->find($program->restaurant_id);
        $images = [];
        if ($program->logo_version !== null || $program->strip_version !== null || $program->stamp_version !== null || $program->icon_version !== null) {
            foreach (LoyaltyProgramImage::query()->where('program_id', $program->getKey())->get() as $image) {
                $images[$image->kind] = $image->png();
            }
        }
        $logo = $images['logo'] ?? null;
        $restaurantLogoVersion = null;
        if ($logo === null && $restaurant !== null) {
            $row = RestaurantLogo::query()->whereKey($restaurant->getKey())->first();
            $bytes = $row === null ? false : base64_decode($row->data, true);
            $logo = is_string($bytes) && $bytes !== '' ? $bytes : null;
            $restaurantLogoVersion = $logo === null ? null : sha1($logo);
        }

        $icon = $images['icon'] ?? ($logo === null ? self::appIcon() : null);
        $background = strtoupper($program->color);
        $foreground = $program->text_color !== null ? strtoupper($program->text_color) : WalletImages::foreground($background);
        $stampColor = $program->stamp_color !== null ? strtoupper($program->stamp_color) : $foreground;
        $version = substr(sha1(implode('|', [
            $background, $foreground, $stampColor, $program->show_name ? '1' : '0', (string) $program->logo_scale, (string) $program->strip_position,
            $program->logo_version, $program->strip_version, $program->stamp_version, $program->icon_version, $restaurantLogoVersion,
            $icon !== null && $program->icon_version === null && $logo === null ? 'app-icon' : '',
        ])), 0, 10);

        return new self(
            $background,
            $foreground,
            $stampColor,
            $program->show_name,
            max(40, min(100, $program->logo_scale)),
            max(0, min(100, $program->strip_position)),
            $logo,
            $images['strip'] ?? null,
            $images['stamp'] ?? null,
            $icon,
            $version,
        );
    }
}
