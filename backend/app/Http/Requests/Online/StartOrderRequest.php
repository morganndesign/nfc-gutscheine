<?php

declare(strict_types=1);

namespace App\Http\Requests\Online;

use App\Http\Requests\ApiRequest;

/** A guest's order in a restaurant's shop (public). */
final class StartOrderRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:1000000'],
            'buyer_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'buyer_name' => ['nullable', 'string', 'max:120'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'gift_message' => ['nullable', 'string', 'max:300'],
            // A gift e-mailed to the recipient (decision 2026-12-20): at once, or in the morning of `send_on`.
            'recipient_email' => ['nullable', 'string', 'email:rfc', 'max:191'],
            'send_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'],
            'card_pickup' => ['sometimes', 'boolean'],
            'locale' => ['nullable', 'string', 'in:de,en,bs'],
            // The buyer agrees to the restaurant's terms (the restaurant is the seller).
            'accept_terms' => ['accepted'],
            // A field people never see: a bot fills it.
            'website' => ['prohibited'],
        ];
    }
}
