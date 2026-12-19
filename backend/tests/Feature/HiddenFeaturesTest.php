<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Leftover dashboard features the platform hides (decision 2026-12-19): menu and tabs only, nothing refused. */
final class HiddenFeaturesTest extends TestCase
{
    public function test_the_session_lists_the_hidden_features_chosen_by_the_owner(): void
    {
        $this->actingAsStaff($this->restaurant(), RoleSlug::Owner);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.platform.hidden_features', ['online_shop', 'pos', 'cash_up', 'web_till', 'api', 'nfc_cards']);
    }

    public function test_the_platform_admin_brings_a_feature_back_with_one_switch(): void
    {
        Sanctum::actingAs(User::factory()->platformAdmin()->create(), ['*']);
        $this->putJson('/api/v1/admin/system-settings', ['settings' => [
            ['key' => 'hidden.cash_up', 'value' => false],
            ['key' => 'hidden.nfc_cards', 'value' => false],
        ]])->assertOk();

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.platform.hidden_features', ['online_shop', 'pos', 'web_till', 'api']);
    }

    public function test_hiding_does_not_refuse_the_feature(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);

        $this->getJson('/api/v1/reports/cash-up')->assertOk();
    }
}
