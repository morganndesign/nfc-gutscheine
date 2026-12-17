<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;
use App\Models\LoyaltyMessage;
use Illuminate\Validation\Rule;

final class SendMessageRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:3', 'max:500'],
            'audience' => ['required', 'string', Rule::in(LoyaltyMessage::AUDIENCES)],
        ];
    }
}
