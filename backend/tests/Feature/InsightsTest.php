<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\Customer;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** The figures behind the charts at the top of the dashboard's pages (redesign 2026-12-22). */
final class InsightsTest extends TestCase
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

    public function test_the_overview_adds_up_and_leaves_corrected_entries_out(): void
    {
        $restaurant = $this->restaurant();
        $a = $this->sell($restaurant, 5000);
        $this->issueVoucher($restaurant, 2500);
        $this->actingAsStaff($restaurant, RoleSlug::Manager);
        $this->redeemWithQr($a->voucher, $a->printable->payload, 3000)->assertCreated();
        $wrong = $this->redeemWithQr($a->voucher, $a->printable->payload, 1000)->json('data.transaction.id');
        $this->postJson("/api/v1/transactions/{$wrong}/reverse", ['reason' => 'Wrong voucher'])->assertCreated();
        // Another restaurant's money never shows up.
        $this->issueVoucher($this->restaurant(), 9900);

        $data = $this->getJson('/api/v1/insights/overview?days=7')->assertOk()
            ->assertJsonPath('data.revenue.total', 7500)
            ->assertJsonPath('data.revenue.previous', 0)
            ->assertJsonPath('data.revenue.by_method.cash', 7500)
            ->assertJsonPath('data.funnel', ['sold' => 2, 'used' => 1, 'half' => 1, 'empty' => 0])
            ->assertJsonPath('data.outstanding.balance', 4500)
            ->assertJsonPath('data.outstanding.media.0', ['medium' => 'printable_qr', 'vouchers' => 2, 'balance' => 4500])
            ->assertJsonPath('data.redemptions', ['count' => 1, 'amount' => 3000])
            ->assertJsonCount(7, 'data.days')
            ->assertJsonCount(2, 'data.top_vouchers')
            ->json('data');
        $this->assertSame(2, collect($data['days'])->sum('sales'));
        $this->assertSame(1, collect($data['days'])->sum('redemptions'));
    }

    public function test_the_period_before_is_compared(): void
    {
        $restaurant = $this->restaurant();
        Carbon::setTestNow(Carbon::now()->subDays(8));
        $this->issueVoucher($restaurant, 4000);
        Carbon::setTestNow();
        $this->issueVoucher($restaurant, 6000);
        $this->actingAsStaff($restaurant, RoleSlug::Manager);

        $this->getJson('/api/v1/insights/overview?days=7')->assertOk()
            ->assertJsonPath('data.revenue.total', 6000)
            ->assertJsonPath('data.revenue.previous', 4000)
            ->assertJsonPath('data.previous', ['sales' => 1, 'redemptions' => 0]);
    }

    public function test_voucher_buckets_and_the_unused_ones(): void
    {
        $restaurant = $this->restaurant();
        Carbon::setTestNow(Carbon::now()->subDays(70));
        $old = $this->issueVoucher($restaurant, 2500);
        Carbon::setTestNow();
        $this->issueVoucher($restaurant, 12000);
        $this->actingAsStaff($restaurant, RoleSlug::Manager);

        $this->getJson('/api/v1/insights/vouchers')->assertOk()
            ->assertJsonPath('data.buckets.0', ['from' => 0, 'to' => 2500, 'vouchers' => 1, 'balance' => 2500])
            ->assertJsonPath('data.buckets.3.vouchers', 1)
            ->assertJsonPath('data.unused', ['vouchers' => 1, 'balance' => 2500])
            ->assertJsonPath('data.counts', ['active' => 2, 'empty' => 0]);
        $this->getJson('/api/v1/vouchers?unused=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $old->id);
    }

    public function test_the_transaction_summary_follows_the_filters(): void
    {
        $restaurant = $this->restaurant();
        $a = $this->sell($restaurant, 5000);
        $this->actingAsStaff($restaurant, RoleSlug::Manager);
        $this->redeemWithQr($a->voucher, $a->printable->payload, 1500)->assertCreated();
        $today = Carbon::now($restaurant->timezone)->toDateString();

        $all = $this->getJson('/api/v1/transactions/summary')->assertOk()
            ->assertJsonPath('data.count', 2)->assertJsonPath('data.sold', 5000)->assertJsonPath('data.redeemed', 1500)
            ->assertJsonPath('data.unit', 'month')->assertJsonCount(12, 'data.series');
        $this->assertSame(['date' => substr($today, 0, 7), 'in' => 5000, 'out' => 1500], $all->json('data.series.11'));

        $this->getJson("/api/v1/transactions/summary?type=redemption&from={$today}&to={$today}")->assertOk()
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.sold', 0)->assertJsonPath('data.redeemed', 1500)
            ->assertJsonPath('data.unit', 'day')->assertJsonPath('data.series', [['date' => $today, 'in' => 0, 'out' => 1500]]);
    }

    public function test_guests_and_loyalty_cards(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Coffee card', 'stamps_required' => 4])->assertCreated()->json('data');
        $card = $this->enrol($program['id'], 'Ana', 'ana@example.com');
        $this->enrol($program['id'], 'Ben', 'ben@example.com');
        foreach ([1, 3] as $count) {
            $this->postJson('/api/v1/loyalty/earn', ['code' => $card, 'count' => $count], $this->idempotency())->assertOk();
        }

        $guests = $this->getJson('/api/v1/insights/customers')->assertOk()
            ->assertJsonCount(1, 'data.top')->assertJsonPath('data.top.0.visits', 2)
            ->assertJsonPath('data.inactive.count', 0)->assertJsonCount(30, 'data.days');
        $this->assertSame(2, collect($guests->json('data.days'))->sum('visits'));

        $this->getJson('/api/v1/insights/loyalty')->assertOk()
            ->assertJsonPath('data.fill', [1, 0, 0, 0, 1])
            ->assertJsonPath('data.ready.count', 1)
            ->assertJsonPath('data.today', ['visits' => 2, 'stamps' => 4, 'rewards' => 0])
            ->assertJsonPath('data.programs.0', ['id' => $program['id'], 'members' => 2, 'average' => 2, 'reward_ready' => 1]);

        // The customer list names each guest's cards.
        $row = collect($this->getJson('/api/v1/customers')->assertOk()->json('data'))->firstWhere('email', 'ana@example.com');
        $this->assertSame('Coffee card', $row['loyalty_cards'][0]['program']);
        $this->assertSame(4, $row['loyalty_cards'][0]['balance']);

        // Away for a month: both guests are missed.
        Carbon::setTestNow(Carbon::now()->addDays(40));
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson('/api/v1/insights/customers')->assertOk()->assertJsonPath('data.inactive.count', 2);
        Carbon::setTestNow();
    }

    public function test_team_devices_and_audit(): void
    {
        $restaurant = $this->restaurant();
        $seller = $this->staff($restaurant, RoleSlug::Manager, ['name' => 'Mia Seller']);
        $this->issueVoucher($restaurant, 3000, $seller);
        $this->actingAsStaff($restaurant, RoleSlug::Owner);

        $team = $this->getJson('/api/v1/insights/team')->assertOk()
            ->assertJsonPath('data.people.0.name', 'Mia Seller')->assertJsonPath('data.people.0.sold', 3000)
            ->assertJsonPath('data.people.0.bookings', 1)->assertJsonCount(24, 'data.hours');
        $this->assertSame(1, $team->json('data.hours')[Carbon::now($restaurant->timezone)->hour]);

        $this->getJson('/api/v1/insights/devices')->assertOk();
        $audit = $this->getJson('/api/v1/insights/audit')->assertOk();
        $this->assertSame($audit->json('data.total'), array_sum($audit->json('data.areas')));
    }

    public function test_each_figure_has_the_permission_of_its_page(): void
    {
        $restaurant = $this->restaurant();
        $this->enableLoyalty($restaurant);
        Customer::factory()->create(['restaurant_id' => $restaurant->id]);
        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        foreach (['insights/overview', 'insights/vouchers', 'insights/customers', 'insights/loyalty', 'insights/team', 'insights/devices', 'insights/audit', 'transactions/summary'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertForbidden();
        }
    }

    /** Adds a guest as the owner and returns the number staff may type for stamps. */
    private function enrol(string $program, string $name, string $email): string
    {
        return (string) $this->postJson('/api/v1/loyalty/cards', ['program_id' => $program, 'first_name' => $name, 'email' => $email, 'consent' => true])
            ->assertCreated()->json('data.number');
    }
}
