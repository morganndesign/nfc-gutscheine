<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\ApiRequest;

/** Platform administrator switches a restaurant's product modules (decision 2026-12-16). */
final class UpdateRestaurantModulesRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vouchers' => ['sometimes', 'boolean'],
            'cards' => ['sometimes', 'boolean'],
            'loyalty' => ['sometimes', 'boolean'],
        ];
    }
}
