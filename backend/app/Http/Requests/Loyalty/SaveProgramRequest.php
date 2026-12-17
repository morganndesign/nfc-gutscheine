<?php

declare(strict_types=1);

namespace App\Http\Requests\Loyalty;

use App\Enums\LoyaltyProgramType;
use App\Http\Requests\ApiRequest;
use App\Models\LoyaltyProgram;
use Illuminate\Validation\Rule;

/** Creates (POST, with `type` and optional rewards) or changes (PATCH) a loyalty program. */
final class SaveProgramRequest extends ApiRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $program = $this->route('program');
        $type = $creating ? $this->input('type') : ($program instanceof LoyaltyProgram ? $program->type->value : null);
        $sometimes = $creating ? 'required' : 'sometimes';

        return [
            'type' => $creating ? ['required', Rule::enum(LoyaltyProgramType::class)] : ['prohibited'],
            'name' => [$sometimes, 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'stamps_required' => $type === LoyaltyProgramType::Stamps->value
                ? [$sometimes, 'integer', 'min:2', 'max:50']
                : ['prohibited'],
            'points_per_unit' => $type === LoyaltyProgramType::Points->value
                ? [$sometimes, 'integer', 'min:1', 'max:1000']
                : ['prohibited'],
            'welcome_bonus' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'color' => ['sometimes', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'join_enabled' => ['sometimes', 'boolean'],
            'ask_phone' => ['sometimes', 'boolean'],
            'ask_birthday' => ['sometimes', 'boolean'],
            'terms' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'birthday_message' => ['sometimes', 'nullable', 'string', 'max:300'],
            // The restaurant on the pass: the iPhone offers the card on the lock screen nearby. Both or neither.
            'location_lat' => ['required_with:location_lng', 'nullable', 'numeric', 'between:-90,90'],
            'location_lng' => ['required_with:location_lat', 'nullable', 'numeric', 'between:-180,180'],
            'location_text' => ['sometimes', 'nullable', 'string', 'max:120'],
            'rewards' => $creating ? ['sometimes', 'array', 'max:20'] : ['prohibited'],
            'rewards.*.name' => ['required', 'string', 'max:120'],
            'rewards.*.description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'rewards.*.cost' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
