<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The owner chooses which managers and waiters sell and top up vouchers (decision 2026-12-22). */
final class StaffSellingTest extends TestCase
{
    private const DEVICE = 'b1a2c3d4-e5f6-4711-8899-aabbccddee22';

    private function sale(): TestResponse
    {
        return $this->withHeaders($this->idempotency())->postJson('/api/v1/vouchers', [
            'value' => 5000, 'form' => 'printable', 'payment' => ['method' => 'cash'], 'recipient_name' => 'Lena',
        ]);
    }

    private function allow(User $owner, User $user, bool $allowed): TestResponse
    {
        $this->actingAs($owner);

        return $this->putJson("/api/v1/users/{$user->id}/selling", ['allowed' => $allowed]);
    }

    public function test_until_the_owner_chooses_managers_sell_and_waiters_do_not(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->staff($restaurant, RoleSlug::Owner);
        $manager = $this->staff($restaurant, RoleSlug::Manager);
        $waiter = $this->staff($restaurant, RoleSlug::Waiter);

        $this->actingAs($owner);
        $list = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->keyBy('id');
        $this->assertNull($list[$owner->id]['can_sell_vouchers'], 'owners always sell');
        $this->assertTrue($list[$manager->id]['can_sell_vouchers']);
        $this->assertFalse($list[$waiter->id]['can_sell_vouchers']);

        $this->actingAs($manager);
        $this->sale()->assertCreated();
        $this->actingAs($waiter);
        $this->sale()->assertForbidden();
    }

    public function test_the_owner_lets_a_waiter_sell_and_takes_it_back(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->staff($restaurant, RoleSlug::Owner);
        $waiter = $this->staff($restaurant, RoleSlug::Waiter);

        $this->allow($owner, $waiter, true)->assertOk()->assertJsonPath('data.can_sell_vouchers', true);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.selling_allowed', 'user_id' => $owner->id, 'auditable_id' => $waiter->id]);

        $this->actingAs($waiter->refresh());
        $permissions = $this->getJson('/api/v1/auth/me')->json('data.permissions');
        $this->assertEqualsCanonicalizing(['vouchers.redeem', 'loyalty.stamp', 'vouchers.sell', 'vouchers.reload'], $permissions);
        // What the print sheet needs, but no voucher number; the lists stay closed.
        $this->sale()->assertCreated()
            ->assertJsonPath('data.initial_value', 5000)
            ->assertJsonPath('data.recipient_name', 'Lena')
            ->assertJsonMissingPath('data.voucher_number');
        $this->getJson('/api/v1/vouchers')->assertForbidden();
        $this->getJson('/api/v1/customers')->assertForbidden();

        $this->allow($owner, $waiter, false)->assertOk()->assertJsonPath('data.can_sell_vouchers', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.selling_revoked', 'auditable_id' => $waiter->id]);
        $this->actingAs($waiter->refresh());
        $this->sale()->assertForbidden();
    }

    public function test_a_manager_without_selling_neither_sells_nor_gives_loyalty(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->staff($restaurant, RoleSlug::Owner);
        $manager = $this->staff($restaurant, RoleSlug::Manager);
        $manager->forceFill(['can_give_loyalty' => true])->save();

        $this->allow($owner, $manager, false)->assertOk()->assertJsonPath('data.can_sell_vouchers', false);

        $this->actingAs($manager->refresh());
        $permissions = $this->getJson('/api/v1/auth/me')->json('data.permissions');
        foreach (['vouchers.sell', 'vouchers.reload', 'vouchers.sell_complimentary'] as $gone) {
            $this->assertNotContains($gone, $permissions);
        }
        $this->assertContains('vouchers.redeem', $permissions);
        $this->sale()->assertForbidden();
    }

    public function test_only_the_owner_of_the_restaurant_chooses_and_never_for_owners(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->staff($restaurant, RoleSlug::Owner);
        $coOwner = $this->staff($restaurant, RoleSlug::Owner);
        $manager = $this->staff($restaurant, RoleSlug::Manager);
        $waiter = $this->staff($restaurant, RoleSlug::Waiter);

        $this->allow($manager, $waiter, true)->assertForbidden();
        $this->allow($waiter, $waiter, true)->assertForbidden();
        $this->allow($owner, $coOwner, false)->assertForbidden()->assertJsonPath('code', 'ROLE_ASSIGNMENT_FORBIDDEN');
        $this->putJson("/api/v1/users/{$waiter->id}/selling", ['allowed' => 'yes'])->assertUnprocessable();
        $this->allow($this->staff($this->restaurant(), RoleSlug::Owner), $waiter, true)->assertNotFound();

        $this->assertNull($waiter->refresh()->can_sell_vouchers);
    }

    public function test_a_new_role_starts_from_its_default(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->staff($restaurant, RoleSlug::Owner);
        $waiter = $this->staff($restaurant, RoleSlug::Waiter);
        $this->allow($owner, $waiter, true)->assertOk();

        $this->patchJson("/api/v1/users/{$waiter->id}", ['role' => 'manager'])->assertOk()->assertJsonPath('data.can_sell_vouchers', true);
        $this->patchJson("/api/v1/users/{$waiter->id}", ['role' => 'waiter'])->assertOk()->assertJsonPath('data.can_sell_vouchers', false);
    }

    public function test_the_choice_reaches_a_signed_in_app_at_once(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->staff($restaurant, RoleSlug::Owner);
        $waiter = $this->staff($restaurant, RoleSlug::Waiter, ['email' => 'anna@example.com']);
        $token = (string) $this->appSignIn([
            'email' => 'anna@example.com', 'password' => 'Password123!', 'device_id' => self::DEVICE, 'device_name' => 'iPhone', 'platform' => 'ios',
        ], 'GiftCardWaiter/2.0.27 (iOS 18; iPhone)')->assertCreated()->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->allow($owner, $waiter, true)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Device-Id' => self::DEVICE]);
        $this->assertContains('vouchers.sell', $this->getJson('/api/v1/auth/me')->assertOk()->json('data.permissions'));
        $this->sale()->assertCreated();

        $waiter->refresh()->forceFill(['can_sell_vouchers' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->sale()->assertForbidden();
    }
}
