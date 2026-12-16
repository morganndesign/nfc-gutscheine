<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Product modules (decision 2026-12-16): switched per platform and per restaurant; off means hidden and refused. */
final class ModulesTest extends TestCase
{
    private function actingAsAdmin(): User
    {
        $admin = User::factory()->platformAdmin()->create();
        Sanctum::actingAs($admin, ['*']);

        return $admin;
    }

    private function setPlatformModule(string $module, bool $on): void
    {
        $this->actingAsAdmin();
        $this->putJson('/api/v1/admin/system-settings', ['settings' => [['key' => "modules.{$module}", 'value' => $on]]])->assertOk();
    }

    public function test_defaults_offer_vouchers_and_cards_but_not_loyalty(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.modules', ['vouchers', 'cards'])
            ->assertJsonPath('data.platform.modules', ['vouchers', 'cards'])
            ->assertJsonPath('data.restaurant.settings.modules', ['vouchers' => true, 'cards' => true, 'loyalty' => false]);

        $this->getJson('/api/v1/app/config')->assertOk()->assertJsonPath('data.modules', ['vouchers', 'cards']);
    }

    public function test_vouchers_switched_off_for_the_platform_are_refused_everywhere(): void
    {
        $restaurant = $this->restaurant();
        $sale = $this->sell($restaurant);
        $this->setPlatformModule('vouchers', false);

        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson('/api/v1/vouchers')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED')->assertJsonPath('context.module', 'vouchers');
        $this->postJson('/api/v1/vouchers', ['value' => 5000, 'form' => 'printable', 'payment' => $this->cashPayment()], $this->idempotency())
            ->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->present($sale->printable->payload)->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->getJson('/api/v1/transactions')->assertForbidden();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.modules', ['cards']);

        // Nothing is deleted: switching it back on restores the voucher and its balance.
        $this->setPlatformModule('vouchers', true);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson("/api/v1/vouchers/{$sale->voucher->id}")->assertOk()->assertJsonPath('data.balance', 5000);
    }

    public function test_admin_switches_modules_for_one_restaurant_only(): void
    {
        $restaurant = $this->restaurant();
        $other = $this->restaurant();
        $this->setPlatformModule('loyalty', true);

        $this->putJson("/api/v1/admin/restaurants/{$restaurant->id}/modules", ['vouchers' => false, 'loyalty' => true])
            ->assertOk()
            ->assertJsonPath('data.modules', ['vouchers' => false, 'cards' => true, 'loyalty' => true])
            ->assertJsonPath('data.enabled', ['cards', 'loyalty']);
        $this->assertTrue(AuditLog::query()->where('action', 'restaurant.modules_updated')->exists());

        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson('/api/v1/vouchers')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.modules', ['cards', 'loyalty']);

        $this->actingAsStaff($other, RoleSlug::Owner);
        $this->getJson('/api/v1/vouchers')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.modules', ['vouchers', 'cards']);
    }

    public function test_a_restaurant_module_stays_off_while_the_platform_does_not_offer_it(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsAdmin();
        $this->putJson("/api/v1/admin/restaurants/{$restaurant->id}/modules", ['loyalty' => true])
            ->assertOk()
            ->assertJsonPath('data.modules.loyalty', true)
            ->assertJsonPath('data.enabled', ['vouchers', 'cards']);
    }

    public function test_cards_switched_off_refuse_card_endpoints_but_keep_vouchers(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsAdmin();
        $this->putJson("/api/v1/admin/restaurants/{$restaurant->id}/modules", ['cards' => false])->assertOk();

        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson('/api/v1/cards')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->getJson('/api/v1/card-orders')->assertForbidden();
        $this->getJson('/api/v1/vouchers')->assertOk();
    }

    public function test_admin_sees_guest_money_on_vouchers_before_switching_them_off(): void
    {
        $restaurant = $this->restaurant();
        $this->issueVoucher($restaurant, 5000);
        $this->issueVoucher($restaurant, 2500);
        $this->actingAsAdmin();

        $this->getJson('/api/v1/admin/modules')
            ->assertOk()
            ->assertJsonPath('data.modules.0.key', 'vouchers')
            ->assertJsonPath('data.modules.0.enabled', true)
            ->assertJsonPath('data.modules.2.key', 'loyalty')
            ->assertJsonPath('data.modules.2.enabled', false)
            ->assertJsonPath('data.outstanding_voucher_balance.'.$restaurant->currency, 7500);
    }

    public function test_only_platform_administrators_switch_modules(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);

        $this->putJson("/api/v1/admin/restaurants/{$restaurant->id}/modules", ['loyalty' => true])->assertForbidden();
        $this->getJson('/api/v1/admin/modules')->assertForbidden();
        $this->putJson('/api/v1/settings/restaurant', ['module_loyalty' => true])->assertOk();
        $this->assertFalse((bool) $restaurant->settings()->firstOrFail()->module_loyalty);
    }

    public function test_the_migration_seeds_the_platform_switches(): void
    {
        $this->assertTrue((bool) SystemSetting::get('modules.vouchers'));
        $this->assertTrue((bool) SystemSetting::get('modules.cards'));
        $this->assertFalse((bool) SystemSetting::get('modules.loyalty'));
    }
}
