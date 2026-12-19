<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\LoyaltyCard;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Services\Loyalty\LoyaltyQr;
use Tests\TestCase;

/**
 * Loyalty cards in the waiter app (decision 2026-12-17): the phone token gives stamps and points and redeems rewards.
 * Notifications are not faked here: the app sign-in reads its code from the e-mail.
 */
final class WaiterAppLoyaltyTest extends TestCase
{
    private function enableLoyalty(Restaurant $restaurant): void
    {
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
    }

    /** @return array{card: string, qr: string} */
    private function join(string $joinCode): array
    {
        $token = $this->postJson("/api/v1/loyalty-join/{$joinCode}", [
            'first_name' => 'Ana',
            'email' => 'gast@example.com',
            'accept_terms' => true,
        ])->assertCreated()->json('data.token');
        $qr = (string) $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->json('data.card.qr');
        $card = LoyaltyCard::query()->withoutGlobalScopes()->where('qr_hash', LoyaltyQr::hashOf($qr))->value('id');

        return ['card' => (string) $card, 'qr' => $qr];
    }

    public function test_the_waiter_app_gives_stamps_and_redeems_rewards_with_its_phone_token(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->postJson('/api/v1/loyalty/programs', [
            'type' => 'stamps',
            'name' => 'Coffee card',
            'stamps_required' => 2,
            'rewards' => [['name' => 'Free coffee', 'cost' => 2]],
        ])->assertCreated()->json('data');
        ['card' => $cardId, 'qr' => $qr] = $this->join($program['join_code']);
        $number = (string) LoyaltyCard::query()->withoutGlobalScopes()->findOrFail($cardId)->number;

        $device = 'c1a2c3d4-e5f6-4711-8899-aabbccddeeff';
        $this->staff($restaurant, RoleSlug::Waiter, ['email' => 'anna@example.com']);
        $token = (string) $this->appSignIn([
            'email' => 'anna@example.com',
            'password' => 'Password123!',
            'device_id' => $device,
            'device_name' => 'Pixel 7',
            'platform' => 'android',
        ])->assertCreated()->assertJsonPath('data.user.modules', fn (array $m): bool => in_array('loyalty', $m, true))->json('data.token');

        $this->app['auth']->forgetGuards();
        $app = fn (): self => $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Device-Id' => $device]);
        $app()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.permissions', ['vouchers.redeem', 'loyalty.stamp']);

        // Typed card number: look up and stamp; the reward needs the guest's QR.
        $app()->postJson('/api/v1/loyalty/scan', ['code' => $number])->assertOk()->assertJsonPath('data.id', $cardId);
        $app()->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $number, 'count' => 2])
            ->assertOk()->assertJsonPath('card.balance', 2);
        $app()->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $qr, 'reward_id' => $program['rewards'][0]['id']])
            ->assertOk()->assertJsonPath('data.reward_name', 'Free coffee')->assertJsonPath('card.balance', 0);

        // Program management stays in the dashboard.
        $app()->getJson('/api/v1/loyalty/programs')->assertForbidden();

        // Switched off for the restaurant: refused at once, no new sign-in needed.
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => false])->save();
        $app()->postJson('/api/v1/loyalty/scan', ['code' => $qr])->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
        $this->assertNotContains('loyalty', $app()->getJson('/api/v1/auth/me')->assertOk()->json('data.modules'));
    }

    public function test_one_card_the_app_pays_and_stamps_every_program_and_tops_up_only_when_the_role_may(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $coffee = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Coffee', 'stamps_required' => 10])->assertCreated()->json('data');
        $beer = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Beer', 'stamps_required' => 8])->assertCreated()->json('data');
        $this->putJson('/api/v1/loyalty/one-card', ['enabled' => true])->assertOk();
        ['qr' => $qr] = $this->join($coffee['join_code']);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 3000, 'payment' => ['method' => 'cash']])
            ->assertCreated();

        $device = 'c1a2c3d4-e5f6-4711-8899-aabbccddeeff';
        $this->staff($restaurant, RoleSlug::Waiter, ['email' => 'anna@example.com']);
        $token = (string) $this->appSignIn([
            'email' => 'anna@example.com',
            'password' => 'Password123!',
            'device_id' => $device,
            'device_name' => 'Pixel 7',
            'platform' => 'android',
        ])->assertCreated()->json('data.token');
        $this->app['auth']->forgetGuards();
        $app = fn (): self => $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Device-Id' => $device]);

        $app()->postJson('/api/v1/loyalty/scan', ['code' => $qr])->assertOk()
            ->assertJsonCount(2, 'one_card.cards')->assertJsonPath('one_card.money.balance', 3000);
        $app()->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 1, 'program_id' => $beer['id']])
            ->assertOk()->assertJsonPath('card.program.id', $beer['id']);
        $app()->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/pay', ['code' => $qr, 'amount' => 1200])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 1800);
        // A waiter does not top up (vouchers.reload is the manager's and owner's).
        $app()->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 500, 'payment' => ['method' => 'cash']])
            ->assertForbidden();
        $app()->postJson('/api/v1/loyalty/one-card/add-voucher', ['code' => $qr, 'voucher_code' => 'GCPV1.unknown'])
            ->assertStatus(422)->assertJsonPath('code', 'MEDIUM_NOT_RECOGNIZED');
        // The owner's switch stays in the dashboard.
        $app()->putJson('/api/v1/loyalty/one-card', ['enabled' => false])->assertForbidden();
    }
}
