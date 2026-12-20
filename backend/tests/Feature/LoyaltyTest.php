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
use App\Services\Loyalty\StampDates;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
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

    public function test_extra_rewards_can_be_deleted_but_the_first_stays(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        // The first reward is the one the program was created with, not the cheapest.
        $program = $this->createProgram(['stamps_required' => 3, 'rewards' => [['name' => 'Free coffee', 'cost' => 3]]])->json('data');
        $extra = $this->postJson("/api/v1/loyalty/programs/{$program['id']}/rewards", ['name' => 'Cookie', 'cost' => 2])
            ->assertCreated()->json('data.id');
        $first = $program['rewards'][0]['id'];

        $rewards = collect($this->getJson("/api/v1/loyalty/programs/{$program['id']}")->assertOk()->json('data.rewards'))->keyBy('id');
        $this->assertFalse($rewards[$first]['removable']);
        $this->assertTrue($rewards[$extra]['removable']);

        // A guest redeems the extra reward before it goes; the card's history keeps its name.
        ['card' => $cardId, 'qr' => $qr] = $this->join($program['join_code']);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk();
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $qr, 'reward_id' => $extra])->assertOk();

        $this->actingAsStaff($restaurant, RoleSlug::Manager);
        $this->deleteJson("/api/v1/loyalty/rewards/{$extra}")->assertForbidden();

        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->deleteJson("/api/v1/loyalty/rewards/{$first}")->assertUnprocessable();
        $this->deleteJson("/api/v1/loyalty/rewards/{$extra}")->assertNoContent();
        $this->deleteJson("/api/v1/loyalty/rewards/{$extra}")->assertNotFound();

        $this->getJson("/api/v1/loyalty/programs/{$program['id']}")->assertOk()
            ->assertJsonCount(1, 'data.rewards')->assertJsonPath('data.rewards.0.id', $first);
        $this->assertSame('Cookie', LoyaltyEvent::query()->withoutGlobalScopes()->where('card_id', $cardId)->where('type', 'redeem')->value('reward_name'));
        $this->assertTrue(AuditLog::query()->where('action', 'loyalty.reward_deleted')->exists());

        // A deleted reward cannot be redeemed any more.
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $qr, 'reward_id' => $extra])->assertUnprocessable();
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

    public function test_the_card_shows_the_day_of_each_stamp_still_on_it(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->createProgram(['stamps_required' => 3, 'rewards' => [['name' => 'Free coffee', 'cost' => 3]]])->json('data');
        ['token' => $token, 'qr' => $qr] = $this->join($program['join_code']);
        $rewardId = $program['rewards'][0]['id'];
        $this->actingAsStaff($restaurant, RoleSlug::Waiter);

        $this->travelTo(Carbon::parse('2026-12-01 12:00:00', 'UTC'));
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk();
        $this->travelTo(Carbon::parse('2026-12-05 12:00:00', 'UTC'));
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk();
        // Four stamps on a card of three: the row shows the three oldest, the ones the reward takes.
        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()
            ->assertJsonPath('data.card.stamp_dates', ['2026-12-01', '2026-12-01', '2026-12-05']);

        // The reward takes the oldest stamps: the one left was given on the 5th.
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $qr, 'reward_id' => $rewardId])->assertOk();
        $this->travelTo(Carbon::parse('2026-12-20 12:00:00', 'UTC'));
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertOk();
        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()
            ->assertJsonPath('data.card.stamp_dates', ['2026-12-05', '2026-12-20']);
        $card = LoyaltyCard::query()->withoutGlobalScopes()->where('qr_hash', LoyaltyQr::hashOf($qr))->firstOrFail();
        $this->assertSame(['5.12.', '20.12.'], StampDates::labels($card, 3));
        $this->assertSame(['5.12.'], StampDates::labels($card, 1));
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

    public function test_the_overview_shows_loyalty_members_visits_and_rewards(): void
    {
        $restaurant = $this->restaurant();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson('/api/v1/dashboard/loyalty')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');

        $this->enableLoyalty($restaurant);
        $coffee = $this->createProgram(['stamps_required' => 3])->json('data');
        $points = $this->postJson('/api/v1/loyalty/programs', ['type' => 'points', 'name' => 'Points', 'points_per_unit' => 2, 'rewards' => [['name' => 'Dessert', 'cost' => 50]]])
            ->assertCreated()->json('data');

        // Ana is in both programs (one guest), Ben only in the stamp card.
        ['qr' => $ana] = $this->join($coffee['join_code'], 'ana@example.com');
        $this->join($points['join_code'], 'ana@example.com');
        ['qr' => $ben] = $this->join($coffee['join_code'], 'ben@example.com');

        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $ana, 'count' => 3])->assertOk();
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $ben, 'count' => 1])->assertOk();
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/redeem', ['code' => $ana, 'reward_id' => $coffee['rewards'][0]['id']])->assertOk();

        $data = $this->getJson('/api/v1/dashboard/loyalty?days=7')->assertOk()->json('data');
        $this->assertSame(2, $data['members']);
        $this->assertSame(2, $data['new_members_this_month']);
        $this->assertSame(2, $data['active_guests']);
        $this->assertSame(0, $data['inactive_guests']);
        $this->assertSame(2, $data['visits_today']);
        $this->assertSame(2, $data['visits_this_month']);
        $this->assertSame(1, $data['rewards_this_month']);
        $this->assertCount(7, $data['daily']);
        $this->assertSame(2, collect($data['daily'])->sum('visits'));
        $this->assertSame(1, collect($data['daily'])->sum('rewards'));
        $this->assertSame(3, collect($data['daily'])->sum('joined'));

        $rows = collect($data['programs'])->keyBy('id');
        $this->assertSame(2, $rows[$coffee['id']]['members']);
        $this->assertSame(2, $rows[$coffee['id']]['visits_this_month']);
        $this->assertSame(1, $rows[$coffee['id']]['rewards_this_month']);
        $this->assertSame(1, $rows[$points['id']]['members']);
        $this->assertSame('redeem', $data['recent'][0]['type']);
        $this->assertSame('Ana', $data['recent'][0]['guest']);

        // A waiter sees no overview; a manager does.
        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->getJson('/api/v1/dashboard/loyalty')->assertForbidden();
        $this->actingAsStaff($restaurant, RoleSlug::Manager);
        $this->getJson('/api/v1/dashboard/loyalty')->assertOk()->assertJsonPath('data.members', 2);
    }
}
