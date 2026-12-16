<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Http\Requests\ApiRequest;

/** A guest joining a program: on the public join page, or enrolled by staff (then with `program_id`). */
final class EnrollRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $staff = $this->route('code') === null;

        return [
            'program_id' => $staff ? ['required', 'uuid'] : ['prohibited'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()\/]*$/'],
            'birthday' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'marketing_consent' => ['sometimes', 'boolean'],
            // Public page only: the guest accepts the program's terms.
            'accept_terms' => $staff ? ['prohibited'] : ['accepted'],
        ];
    }
}
