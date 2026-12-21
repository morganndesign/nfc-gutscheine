<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

/**
 * The recipient of a gift link adds it to Wallet: they join the restaurant's card and accept its terms themselves, or
 * (`existing`) put it on the card they already have, with only its e-mail address.
 */
final class GiftClaimRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:200'],
            'existing' => ['sometimes', 'boolean'],
            'first_name' => ['exclude_if:existing,true', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()\/]*$/'],
            'birthday' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'marketing_consent' => ['sometimes', 'boolean'],
            'accept_terms' => ['exclude_if:existing,true', 'accepted'],
        ];
    }
}
