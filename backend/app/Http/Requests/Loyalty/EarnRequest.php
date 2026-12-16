<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

/** Stamps (`count`) or points for a bill (`spend`, minor units) on a scanned card. */
final class EarnRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:100'],
            'count' => ['sometimes', 'nullable', 'integer'],
            'spend' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
