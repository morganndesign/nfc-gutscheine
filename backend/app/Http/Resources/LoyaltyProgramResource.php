<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\RestaurantSetting;
use App\Services\Vouchers\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoyaltyProgram
 */
final class LoyaltyProgramResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var LoyaltyProgram $p */
        $p = $this->resource;

        $joinUrl = rtrim((string) config('giftcard.frontend_url'), '/').'/l/'.$p->join_code;

        return [
            'id' => $p->id,
            'type' => $p->type->value,
            'name' => $p->name,
            'description' => $p->description,
            'stamps_required' => $p->stamps_required,
            'points_per_unit' => $p->points_per_unit,
            'welcome_bonus' => $p->welcome_bonus,
            'color' => $p->color,
            // The Wallet pass design; picture URLs carry their version, null = no picture of that kind.
            'text_color' => $p->text_color,
            'stamp_color' => $p->stamp_color,
            'show_name' => $p->show_name,
            'logo_scale' => $p->logo_scale,
            'strip_position' => $p->strip_position,
            'logo_url' => self::image($p, 'logo'),
            'strip_url' => self::image($p, 'strip'),
            'stamp_url' => self::image($p, 'stamp'),
            'icon_url' => self::image($p, 'icon'),
            // Used on the pass when the program has no logo of its own.
            'restaurant_logo_url' => self::restaurantLogo($p),
            'info_reservation_url' => $p->info_reservation_url,
            'info_phone' => $p->info_phone,
            'info_email' => $p->info_email,
            'info_website' => $p->info_website,
            'info_address' => $p->info_address,
            'info_hours' => $p->info_hours,
            'info_privacy_url' => $p->info_privacy_url,
            'info_menu_url' => $p->info_menu_url,
            'info_review_url' => $p->info_review_url,
            'info_instagram_url' => $p->info_instagram_url,
            'info_facebook_url' => $p->info_facebook_url,
            'info_tiktok_url' => $p->info_tiktok_url,
            'join_code' => $p->join_code,
            'join_url' => $joinUrl,
            // For the counter poster: guests scan it with the phone camera to join.
            'join_qr_svg' => app(QrCodeService::class)->svg($joinUrl, 320),
            'join_enabled' => $p->join_enabled,
            'ask_phone' => $p->ask_phone,
            'ask_birthday' => $p->ask_birthday,
            'terms' => $p->terms,
            'birthday_message' => $p->birthday_message,
            'winback_message' => $p->winback_message,
            'winback_days' => $p->winback_days,
            'location_lat' => $p->location_lat,
            'location_lng' => $p->location_lng,
            'location_text' => $p->location_text,
            'status' => $p->status,
            'rewards' => $this->whenLoaded('rewards', static function () use ($p): array {
                // The first reward cannot be deleted (LoyaltyProgramService::deleteReward).
                $first = $p->rewards->sortBy([['created_at', 'asc'], ['id', 'asc']])->first()?->id;

                return $p->rewards->sortBy('cost')->values()->map(static fn (LoyaltyReward $r): array => self::reward($r) + ['removable' => $r->id !== $first])->all();
            }),
            'cards_count' => $this->whenCounted('cards'),
            'created_at' => $p->created_at->toIso8601String(),
        ];
    }

    private static function restaurantLogo(LoyaltyProgram $p): ?string
    {
        $version = RestaurantSetting::query()->where('restaurant_id', $p->restaurant_id)->value('logo_version');

        return is_string($version) ? '/api/v1/restaurant/logo?v='.substr($version, 0, 16) : null;
    }

    private static function image(LoyaltyProgram $p, string $kind): ?string
    {
        $version = $p->getAttribute("{$kind}_version");

        return is_string($version) ? "/api/v1/loyalty/programs/{$p->id}/images/{$kind}?v=".substr($version, 0, 16) : null;
    }

    /** @return array<string, mixed> */
    public static function reward(LoyaltyReward $r): array
    {
        return [
            'id' => $r->id,
            'name' => $r->name,
            'description' => $r->description,
            'cost' => $r->cost,
            'active' => $r->active,
        ];
    }
}
