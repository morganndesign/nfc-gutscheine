<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

final class SaveRewardRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $sometimes = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$sometimes, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'cost' => [$sometimes, 'integer', 'min:1', 'max:1000000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
