<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

/** One card for everything: pay `amount` (minor units) with the money on the scanned card. */
final class OneCardPayRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer:strict', 'min:1', 'max:100000000'],
        ];
    }
}
