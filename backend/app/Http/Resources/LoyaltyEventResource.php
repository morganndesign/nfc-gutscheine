<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LoyaltyEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoyaltyEvent
 */
final class LoyaltyEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var LoyaltyEvent $e */
        $e = $this->resource;

        return [
            'id' => $e->id,
            'card_id' => $e->card_id,
            'type' => $e->type->value,
            'amount' => $e->amount,
            'balance_before' => $e->balance_before,
            'balance_after' => $e->balance_after,
            'reward_id' => $e->reward_id,
            'reward_name' => $e->reward_name,
            'spend' => $e->spend,
            'note' => $e->note,
            'user' => $this->whenLoaded('user', static fn (): ?array => $e->user === null ? null : ['id' => $e->user->id, 'name' => $e->user->name]),
            'created_at' => $e->created_at->toIso8601String(),
        ];
    }
}
