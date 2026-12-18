<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

final class RedeemRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100'],
            // One card for everything: another program of the guest, reached through the scanned card.
            'program_id' => ['sometimes', 'nullable', 'uuid'],
            'reward_id' => ['required', 'uuid'],
        ];
    }
}
