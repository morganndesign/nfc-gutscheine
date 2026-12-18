<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

/** One card for everything: the guest's card QR and the QR of a printed voucher that moves onto it. */
final class OneCardAddVoucherRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100'],
            'voucher_code' => ['required', 'string', 'max:100'],
        ];
    }
}
