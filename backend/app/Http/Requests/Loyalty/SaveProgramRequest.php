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
            'winback_message' => ['sometimes', 'nullable', 'string', 'max:300'],
            'winback_days' => ['sometimes', 'integer', 'min:7', 'max:365'],
            // The restaurant on the pass: the iPhone offers the card on the lock screen nearby. Both or neither.
            'location_lat' => ['required_with:location_lng', 'nullable', 'numeric', 'between:-90,90'],
            'location_lng' => ['required_with:location_lat', 'nullable', 'numeric', 'between:-180,180'],
            'location_text' => ['sometimes', 'nullable', 'string', 'max:120'],
            // The look of the Wallet pass (pictures are uploaded on their own) and the info on its back.
            'text_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'stamp_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'show_name' => ['sometimes', 'boolean'],
            'logo_scale' => ['sometimes', 'integer', 'min:40', 'max:100'],
            'strip_position' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'info_reservation_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^\+?[0-9][0-9 ()\/.-]{2,38}$/'],
            'info_email' => ['sometimes', 'nullable', 'string', 'max:190', 'email'],
            'info_website' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_address' => ['sometimes', 'nullable', 'string', 'max:300'],
            'info_hours' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'info_privacy_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_menu_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_review_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_instagram_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_facebook_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'info_tiktok_url' => ['sometimes', 'nullable', 'string', 'max:500', 'url:https,http'],
            'rewards' => $creating ? ['sometimes', 'array', 'max:20'] : ['prohibited'],
            'rewards.*.name' => ['required', 'string', 'max:120'],
            'rewards.*.description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'rewards.*.cost' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
