<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Leftover dashboard features the platform hides (decision 2026-12-19): menu and tabs only, nothing refused. */
final class HiddenFeaturesTest extends TestCase
{
    /** The online shop came back on 2026-12-20 (gifts to Wallet); the rest stays hidden. */
    public function test_the_session_lists_the_hidden_features_chosen_by_the_owner(): void
    {
        $this->actingAsStaff($this->restaurant(), RoleSlug::Owner);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.platform.hidden_features', ['pos', 'cash_up', 'web_till', 'api', 'nfc_cards']);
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
            ->assertJsonPath('data.platform.hidden_features', ['pos', 'web_till', 'api']);
    }

    public function test_hiding_does_not_refuse_the_feature(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);

        $this->getJson('/api/v1/reports/cash-up')->assertOk();
    }

    public function test_switches_added_by_a_migration_are_seen_despite_the_settings_cache(): void
    {
        // A server that cached its settings before the switches existed (as production did).
        DB::table('system_settings')->where('key', 'like', 'hidden.%')->delete();
        SystemSetting::get('hidden.cash_up');
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_24_000001_hidden_features.php');
        $migration->up();

        $this->assertTrue((bool) SystemSetting::get('hidden.cash_up'));
    }

    public function test_the_follow_up_migration_drops_a_stale_settings_cache(): void
    {
        SystemSetting::get('hidden.cash_up');
        Cache::forever(SystemSetting::CACHE_KEY, []);
        $this->assertNull(SystemSetting::get('hidden.cash_up'));

        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_24_000002_forget_system_settings_cache.php');
        $migration->up();

        $this->assertTrue((bool) SystemSetting::get('hidden.cash_up'));
    }
}
