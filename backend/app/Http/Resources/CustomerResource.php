<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Customer;
use App\Models\LoyaltyCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
final class CustomerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Customer $customer */
        $customer = $this->resource;

        return [
            'id' => $customer->id,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'full_name' => $customer->full_name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'notes' => $customer->notes,
            'marketing_consent' => $customer->marketing_consent,
            'anonymized' => $customer->anonymized_at !== null,
            'vouchers_count' => $this->whenCounted('vouchers'),
            // Has the restaurant's Wallet card: a voucher sold to them can go straight onto it (2026-12-22).
            'has_wallet_card' => $this->whenHas('loyalty_cards_exists', static fn ($v): bool => (bool) $v),
            // The guest's cards in active programs (list view, for those who may see loyalty).
            'loyalty_cards' => $this->whenLoaded('loyaltyCards', static fn (): array => $customer->loyaltyCards
                ->filter(static fn (LoyaltyCard $c): bool => $c->program->isActive())
                ->map(static fn (LoyaltyCard $c): array => [
                    'id' => $c->id,
                    'program' => $c->program->name,
                    'type' => $c->program->type->value,
                    'balance' => $c->balance,
                    'stamps_required' => $c->program->stamps_required,
                    'last_visit_at' => $c->last_visit_at?->toIso8601String(),
                ])->values()->all()),
            'vouchers_balance' => $this->whenAggregated('vouchers', 'balance', 'sum', static fn ($v): int => (int) $v),
            'created_at' => $customer->created_at->toIso8601String(),
        ];
    }
}
