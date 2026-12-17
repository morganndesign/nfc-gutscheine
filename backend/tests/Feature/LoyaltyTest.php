<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Notifications\LoyaltyCardLinkNotification;
use App\Services\Integrity\ChainVerifier;
use App\Services\Loyalty\LoyaltyQr;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Loyalty module (decision 2026-12-16): programs, joining, stamps and points at the till, rewards, corrections. */
final class LoyaltyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function enableLoyalty(Restaurant $restaurant): void
    {
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
    }

    /** @param  array<string, mixed>  $overrides */
    private function createProgram(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/loyalty/programs', $overrides + [
            'type' => 'stamps',
            'name' => 'Coffee card',
            'stamps_required' => 10,
        ]);
    }

    /** @return array{card: string, token: string, qr: string} */
    private function join(string $joinCode, string $email = 'gast@example.com'): array
    {
        $token = $this->postJson("/api/v1/loyalty-join/{$joinCode}", [
            'first_name' => 'Ana',
            'email' => $email,
            'accept_terms' => true,
        ])->assertCreated()->json('data.token');
        $qr = $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->json('data.card.qr');
        $card = LoyaltyCard::query()->withoutGlobalScopes()->where('qr_hash', LoyaltyQr::hashOf($qr))->value('id');

        return ['card' => (string) $card, 'token' => (string) $token, 'qr' => (string) $qr];
    }

    public function test_loyalty_is_off_until_the_platform_and_the_restaurant_switch_it_on(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson('/api/v1/loyalty/programs')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');

        $this->enableLoyalty($restaurant);
        $this->getJson('/api/v1/loyalty/programs')->assertOk()->assertJsonPath('data', []);
    }

    public function test_an_owner_creates_a_stamp_card_with_a_default_reward(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);

        $this->createProgram(['points_per_unit' => 5])->assertUnprocessable();
        $response = $this->createProgram()->assertCreated()
            ->assertJsonPath('data.type', 'stamps')
            ->assertJsonPath('data.stamps_required', 10)
            ->assertJsonPath('data.points_per_unit', null)
            ->assertJsonPath('data.rewards.0.name', 'Coffee card')
            ->assertJsonPath('data.rewards.0.cost', 10);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', (string) $response->json('data.join_code'));
        $this->assertTrue(AuditLog::query()->where('action', 'loyalty.program_created')->exists());

        // The type never changes.
        $id = $response->json('data.id');
        $this->patchJson("/api/v1/loyalty/programs/{$id}", ['type' => 'points'])->assertUnprocessable();
        $this->patchJson("/api/v1/loyalty/programs/{$id}", ['name' => 'Kaffeekarte', 'stamps_required' => 8])
            ->assertOk()->assertJsonPath('data.name', 'Kaffeekarte')->assertJsonPath('data.stamps_required', 8);
    }

    public function test_managers_and_waiters_cannot_change_programs(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Manager);
        $this->createProgram()->assertForbidden();
        $this->getJson('/api/v1/loyalty/programs')->assertOk();

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->getJson('/api/v1/loyalty/programs')->assertForbidden();
    }

    public function test_a_guest_joins_on_the_public_page_and_sees_the_card(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $code = $this->createProgram(['welcome_bonus' => 1])->json('data.join_code');

        $this->getJson("/api/v1/loyalty-join/{$code}")->assertOk()
            ->assertJsonPath('data.name', 'Coffee card')
            ->assertJsonPath('data.restaurant.name', $restaurant->name);
        $this->postJson("/api/v1/loyalty-join/{$code}", ['first_name' => 'Ana', 'email' => 'ana@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('accept_terms');

        ['token' => $token, 'qr' => $qr] = $this->join($code, 'Ana@Example.com');
        $this->assertStringStartsWith('GCPL1.', $qr);
        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()
            ->assertJsonPath('data.card.balance', 1)
            ->assertJsonPath('data.card.first_name', 'Ana')
            ->assertJsonPath('data.program.stamps_required', 10);
        $this->assertSame(1, Customer::query()->withoutGlobalScopes()->where('email', 'ana@example.com')->count());
        Notification::assertSentOnDemand(LoyaltyCardLinkNotification::class, static fn ($n, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ana@example.com');

        // Joining again with the same address reveals nothing: a new link goes to that address only.
        $this->postJson("/api/v1/loyalty-join/{$code}", ['first_name' => 'Mallory', 'email' => 'ana@example.com', 'accept_terms' => true])
            ->assertStatus(202)->assertJsonPath('data.status', 'link_sent')->assertJsonMissingPath('data.token');
        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_PROGRAM_UNAVAILABLE');
        $this->assertSame(1, LoyaltyCard::query()->withoutGlobalScopes()->count());
    }

    public function test_the_join_page_closes_with_the_module_or_the_program(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->createProgram()->json('data');

        $this->patchJson("/api/v1/loyalty/programs/{$program['id']}", ['join_enabled' => false])->assertOk();
        $this->getJson("/api/v1/loyalty-join/{$program['join_code']}")->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_PROGRAM_UNAVAILABLE');
        $this->patchJson("/api/v1/loyalty/programs/{$program['id']}", ['join_enabled' => true])->assertOk();
        $this->getJson("/api/v1/loyalty-join/{$program['join_code']}")->assertOk();

        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => false])->save();
        $this->getJson("/api/v1/loyalty-join/{$program['join_code']}")->assertUnprocessable();
        $this->getJson('/api/v1/loyalty-join/unknown123')->assertUnprocessable();
    }

    public function test_a_waiter_scans_the_card_gives_stamps_and_redeems_the_reward(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->createProgram(['stamps_required' => 3, 'rewards' => [['name' => 'Free coffee', 'cost' => 3]]])->json('data');
        ['card' => $cardId, 'qr' => $qr] = $this->join($program['join_code']);
        $rewardId = $program['rewards'][0]['id'];

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->postJson('/api/v1/loyalty/scan', ['code' => $qr])->assertOk()
            ->assertJsonPath('data.balance', 0)
            ->assertJsonPath('data.available_rewards.0.affordable', false);

        $key = $this->idempotency();
        $this->withHeaders($key)->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk()->assertJsonPath('card.balance', 2);
        // A retry with the same key answers the first result and stamps nothing.
        $this->withHeaders($key)->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk()->assertJsonPath('card.balance', 2);
        $this->withHeaders($key)->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 3])->assertConflict();

        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $qr, 'reward_id' => $rewardId])
            ->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_BALANCE_INSUFFICIENT');
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertOk()->assertJsonPath('card.balance', 3);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $qr, 'reward_id' => $rewardId])
            ->assertOk()->assertJsonPath('data.type', 'redeem')->assertJsonPath('data.reward_name', 'Free coffee')->assertJsonPath('card.balance', 0);

        $card = LoyaltyCard::query()->withoutGlobalScopes()->findOrFail($cardId);
        $this->assertSame(2, $card->visits);
        $this->assertSame(1, $card->rewards_redeemed);
        $this->assertSame(0, (int) LoyaltyEvent::query()->withoutGlobalScopes()->where('card_id', $cardId)->sum('amount'));
        $this->assertSame([], app(ChainVerifier::class)->verify());
    }

    public function test_earning_needs_the_card_and_limits_stamps(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->createProgram()->json('data');
        ['qr' => $qr] = $this->join($program['join_code']);

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertStatus(400);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 11])
            ->assertUnprocessable()->assertJsonPath('code', 'INVALID_AMOUNT');
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => 'GCPL1.'.str_repeat('A', 43)])
            ->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_CARD_NOT_RECOGNIZED');
        // A voucher's QR is never a loyalty card.
        $voucherQr = $this->sell($restaurant)->printable?->payload;
        $this->postJson('/api/v1/loyalty/scan', ['code' => (string) $voucherQr])->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_CARD_NOT_RECOGNIZED');
    }

    public function test_staff_can_type_the_card_number_for_stamps_but_rewards_need_the_qr(): void
    {
        $restaurant = $this->restaurant();
        $other = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->enableLoyalty($other);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        ['card' => $cardId] = $this->join($this->createProgram()->json('data.join_code'));
        $number = (string) LoyaltyCard::query()->withoutGlobalScopes()->findOrFail($cardId)->number;
        $spaced = substr($number, 0, 4).' '.substr($number, 4);

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->postJson('/api/v1/loyalty/scan', ['code' => $spaced])->assertOk()->assertJsonPath('data.id', $cardId);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $number])->assertOk();
        $this->assertSame(1, LoyaltyCard::query()->withoutGlobalScopes()->findOrFail($cardId)->balance);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $number, 'reward_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_QR_REQUIRED');

        // Another restaurant's staff cannot use the number.
        $this->actingAsStaff($other, RoleSlug::Owner);
        $this->postJson('/api/v1/loyalty/scan', ['code' => $number])->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_CARD_NOT_RECOGNIZED');
    }

    public function test_the_waiter_app_gives_stamps_and_redeems_rewards_with_its_phone_token(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->createProgram(['stamps_required' => 2, 'rewards' => [['name' => 'Free coffee', 'cost' => 2]]])->json('data');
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

    public function test_cards_of_another_restaurant_are_not_recognized(): void
    {
        $mine = $this->restaurant();
        $other = $this->restaurant();
        $this->enableLoyalty($mine);
        $this->enableLoyalty($other);
        $this->actingAsStaff($other, RoleSlug::Owner);
        ['qr' => $qr, 'card' => $cardId] = $this->join($this->createProgram()->json('data.join_code'));

        $this->actingAsStaff($mine, RoleSlug::Owner);
        $this->postJson('/api/v1/loyalty/scan', ['code' => $qr])->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_CARD_NOT_RECOGNIZED');
        $this->getJson("/api/v1/loyalty/cards/{$cardId}")->assertNotFound();
    }

    public function test_points_are_given_for_the_bill(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->postJson('/api/v1/loyalty/programs', ['type' => 'points', 'name' => 'Points', 'stamps_required' => 10, 'points_per_unit' => 2])->assertUnprocessable();
        $program = $this->postJson('/api/v1/loyalty/programs', ['type' => 'points', 'name' => 'Points', 'points_per_unit' => 2, 'rewards' => [['name' => 'Dessert', 'cost' => 50]]])
            ->assertCreated()->json('data');
        ['qr' => $qr] = $this->join($program['join_code']);

        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertUnprocessable()->assertJsonPath('code', 'INVALID_AMOUNT');
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'spend' => 2590])
            ->assertOk()->assertJsonPath('data.amount', 51)->assertJsonPath('data.spend', 2590)->assertJsonPath('card.balance', 51)
            ->assertJsonPath('card.available_rewards.0.affordable', true);
    }

    public function test_managers_correct_a_card_with_a_reason_and_block_it(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $owner = $this->actingAsStaff($restaurant, RoleSlug::Owner);
        ['qr' => $qr, 'card' => $cardId] = $this->join($this->createProgram()->json('data.join_code'));

        $this->withHeaders($this->idempotency())->postJson("/api/v1/loyalty/cards/{$cardId}/adjust", ['amount' => -1, 'reason' => 'mistake'])
            ->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_BALANCE_INSUFFICIENT');
        $this->withHeaders($this->idempotency())->postJson("/api/v1/loyalty/cards/{$cardId}/adjust", ['amount' => 4, 'reason' => 'forgot last week'])
            ->assertOk()->assertJsonPath('card.balance', 4)->assertJsonPath('data.note', 'forgot last week');

        $this->postJson("/api/v1/loyalty/cards/{$cardId}/block", ['reason' => 'shared online'])->assertOk()->assertJsonPath('data.status', 'blocked');
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])
            ->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_CARD_BLOCKED');

        $this->getJson("/api/v1/loyalty/cards/{$cardId}")->assertOk()
            ->assertJsonPath('data.balance', 4)
            ->assertJsonPath('events.0.type', 'adjust')
            ->assertJsonPath('events.0.user.id', $owner->id);
        $this->getJson('/api/v1/loyalty/cards?search=Ana')->assertOk()->assertJsonPath('data.0.id', $cardId);

        $this->actingAsStaff($restaurant, RoleSlug::Manager);
        $this->withHeaders($this->idempotency())->postJson("/api/v1/loyalty/cards/{$cardId}/adjust", ['amount' => 1, 'reason' => 'nice guest'])->assertForbidden();
    }

    public function test_staff_enrol_a_guest_who_then_gets_the_link(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $programId = $this->createProgram()->json('data.id');

        $this->postJson('/api/v1/loyalty/cards', ['program_id' => $programId, 'first_name' => 'Ivo', 'email' => 'ivo@example.com'])
            ->assertCreated()->assertJsonPath('data.customer.full_name', 'Ivo')->assertJsonMissingPath('data.qr');
        $this->postJson('/api/v1/loyalty/cards', ['program_id' => $programId, 'first_name' => 'Ivo', 'email' => 'IVO@example.com'])
            ->assertConflict()->assertJsonPath('code', 'LOYALTY_ALREADY_MEMBER');
        Notification::assertSentTimes(LoyaltyCardLinkNotification::class, 1);
    }

    public function test_an_archived_program_takes_no_stamps_and_history_cannot_change(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->createProgram()->json('data');
        ['qr' => $qr] = $this->join($program['join_code']);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertOk();

        $this->postJson("/api/v1/loyalty/programs/{$program['id']}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])
            ->assertUnprocessable()->assertJsonPath('code', 'LOYALTY_PROGRAM_UNAVAILABLE');

        $this->expectException(\Throwable::class);
        DB::table('loyalty_events')->update(['amount' => 100]);
    }
}
