<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyReward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member card for staff. Never carries the QR: staff scan it from the guest's phone.
 *
 * @mixin LoyaltyCard
 */
final class LoyaltyCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var LoyaltyCard $c */
        $c = $this->resource;
        $program = $c->relationLoaded('program') ? $c->program : null;

        return [
            'id' => $c->id,
            'number' => $c->number,
            'status' => $c->status->value,
            'balance' => $c->balance,
            'lifetime_earned' => $c->lifetime_earned,
            'rewards_redeemed' => $c->rewards_redeemed,
            'visits' => $c->visits,
            'last_visit_at' => $c->last_visit_at?->toIso8601String(),
            'birthday' => $c->birthday?->toDateString(),
            'created_at' => $c->created_at->toIso8601String(),
            'program' => $program === null ? null : [
                'id' => $program->id,
                'type' => $program->type->value,
                'name' => $program->name,
                'stamps_required' => $program->stamps_required,
                'points_per_unit' => $program->points_per_unit,
                'color' => $program->color,
                'status' => $program->status,
            ],
            'customer' => $this->whenLoaded('customer', static fn (): array => [
                'id' => $c->customer->id,
                'full_name' => $c->customer->full_name,
                'email' => $c->customer->email,
                'phone' => $c->customer->phone,
            ]),
            // One card for everything, in the member list: all the guest's programs, the money, visits in total.
            'one_card' => $c->relationLoaded('oneCardSummary') ? $c->getRelation('oneCardSummary') : null,
            // What the guest can have now (scan screen).
            'available_rewards' => $program !== null && $program->relationLoaded('rewards')
                ? $program->rewards->where('active', true)->sortBy('cost')->values()
                    ->map(static fn (LoyaltyReward $r): array => LoyaltyProgramResource::reward($r) + ['affordable' => $r->cost <= $c->balance])->all()
                : null,
        ];
    }
}
