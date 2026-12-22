<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Customer;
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
            'vouchers_balance' => $this->whenAggregated('vouchers', 'balance', 'sum', static fn ($v): int => (int) $v),
            'created_at' => $customer->created_at->toIso8601String(),
        ];
    }
}
