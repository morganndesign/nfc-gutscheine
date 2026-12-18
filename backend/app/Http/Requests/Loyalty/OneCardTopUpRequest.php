<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;
use App\Http\Requests\Vouchers\PaymentRules;

/** One card for everything: money onto the scanned card (`amount` in minor units, and how the guest paid). */
final class OneCardTopUpRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer:strict', 'min:1', 'max:100000000'],
            ...PaymentRules::rules(),
        ];
    }
}
