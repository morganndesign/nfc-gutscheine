<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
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
            'join_code' => $p->join_code,
            'join_url' => $joinUrl,
            // For the counter poster: guests scan it with the phone camera to join.
            'join_qr_svg' => app(QrCodeService::class)->svg($joinUrl, 320),
            'join_enabled' => $p->join_enabled,
            'ask_phone' => $p->ask_phone,
            'ask_birthday' => $p->ask_birthday,
            'terms' => $p->terms,
            'birthday_message' => $p->birthday_message,
            'location_lat' => $p->location_lat,
            'location_lng' => $p->location_lng,
            'location_text' => $p->location_text,
            'status' => $p->status,
            'rewards' => $this->whenLoaded('rewards', static fn () => $p->rewards->sortBy('cost')->values()->map(static fn (LoyaltyReward $r): array => self::reward($r))->all()),
            'cards_count' => $this->whenCounted('cards'),
            'created_at' => $p->created_at->toIso8601String(),
        ];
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
