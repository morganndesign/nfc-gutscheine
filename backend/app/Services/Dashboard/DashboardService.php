<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\LoyaltyCardStatus;
use App\Enums\LoyaltyEventType;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\TransactionType;
use App\Enums\VoucherStatus;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\Vouchers\VoucherService;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aggregated KPIs and chart series for the restaurant dashboard.
 * All figures are in minor units and computed in the restaurant's timezone.
 */
final class DashboardService
{
    private const NOT_REVERSED = 'NOT EXISTS (SELECT 1 FROM voucher_transactions r WHERE r.related_transaction_id = voucher_transactions.id)';

    private const PAID = 'NOT EXISTS (SELECT 1 FROM payments p WHERE p.id = voucher_transactions.payment_id AND p.method = ?)';

    /** Money kept, per ledger entry: paid sales and reloads that were not reversed, minus refund payouts (like the KPI). */
    private const KEPT = 'SUM(CASE WHEN type IN (?, ?) AND '.self::NOT_REVERSED.' AND '.self::PAID.' THEN amount'
        .' WHEN type = ? THEN -COALESCE((SELECT p.amount FROM payments p WHERE p.id = voucher_transactions.payment_id), 0)'
        .' ELSE 0 END)';

    /**
     * @return array<string, int|string>
     */
    public function stats(Restaurant $restaurant): array
    {
        $tz = $restaurant->timezone;
        $now = Carbon::now($tz);
        $todayStart = $now->copy()->startOfDay()->utc();
        $monthStart = $now->copy()->startOfMonth()->utc();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth()->utc();

        $statusCounts = Voucher::query()
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(static fn ($v): int => (int) $v);

        // Liability towards guests: every voucher with a balance, expired and blocked ones included.
        $outstanding = Voucher::query()->outstanding()
            ->selectRaw('COUNT(*) as vouchers, COALESCE(SUM(balance), 0) as balance')
            ->toBase()->first();

        $today = VoucherTransaction::query()->where('created_at', '>=', $todayStart);
        $todayCount = (clone $today)->count();
        $todayRedeemed = (int) -(clone $today)->ofType(TransactionType::Redemption)->notReversed()->sum('amount');

        $monthlyRedeemed = (int) -VoucherTransaction::query()
            ->ofType(TransactionType::Redemption)
            ->notReversed()
            ->where('created_at', '>=', $monthStart)
            ->sum('amount');

        return [
            'currency' => $restaurant->currency,
            // Sold: paid vouchers whose sale stands (not loyalty, not cancelled; audit L6/Q8).
            'vouchers_sold' => $this->sold()->count(),
            'vouchers_sold_this_month' => $this->sold()->where('created_at', '>=', $monthStart)->count(),
            'vouchers_active' => $statusCounts->get(VoucherStatus::Active->value, 0),
            'vouchers_empty' => Voucher::query()->where('status', VoucherStatus::Active->value)->where('balance', 0)->count(),
            'vouchers_blocked' => $statusCounts->get(VoucherStatus::Blocked->value, 0),
            'vouchers_expired' => $statusCounts->get(VoucherStatus::Expired->value, 0),
            'outstanding_balance' => (int) ($outstanding->balance ?? 0),
            'outstanding_vouchers' => (int) ($outstanding->vouchers ?? 0),
            'today_transactions' => $todayCount,
            'today_redeemed' => $todayRedeemed,
            'monthly_revenue' => $this->salesBetween($monthStart, null),
            'previous_month_revenue' => $this->salesBetween($previousMonthStart, $monthStart),
            'monthly_redeemed' => $monthlyRedeemed,
            'expiring_soon' => Voucher::query()
                ->where('status', VoucherStatus::Active->value)
                ->where('balance', '>', 0)
                ->whereBetween('expires_at', [Carbon::now(), Carbon::now()->addDays(30)])
                ->count(),
        ];
    }

    /**
     * Daily sold (money kept, as the revenue KPI) vs. redeemed amounts for the last $days days (inclusive of today).
     *
     * @return list<array{date: string, sold: int, redeemed: int, transactions: int}>
     */
    public function dailySeries(Restaurant $restaurant, int $days = 30): array
    {
        $tz = $restaurant->timezone;
        $end = Carbon::now($tz)->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();

        $bucket = $this->dateBucket('created_at', $tz, $start, $end, 'day');

        $rows = VoucherTransaction::query()
            ->selectRaw("{$bucket} as bucket")
            ->selectRaw(self::KEPT.' as sold', $this->keptBindings())
            ->selectRaw('SUM(CASE WHEN type = ? AND '.self::NOT_REVERSED.' THEN -amount ELSE 0 END) as redeemed', [TransactionType::Redemption->value])
            ->selectRaw('COUNT(*) as transactions')
            ->where('created_at', '>=', $start->copy()->utc())
            ->where('created_at', '<=', $end->copy()->utc())
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $series = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $row = $rows->get($key);
            $series[] = [
                'date' => $key,
                'sold' => (int) ($row->sold ?? 0),
                'redeemed' => (int) ($row->redeemed ?? 0),
                'transactions' => (int) ($row->transactions ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Revenue (money kept: paid sales and reloads minus refund payouts) and redemptions per month for the last
     * $months months, in one query.
     *
     * @return list<array{month: string, revenue: int, redeemed: int}>
     */
    public function monthlySeries(Restaurant $restaurant, int $months = 12): array
    {
        $tz = $restaurant->timezone;
        $start = Carbon::now($tz)->startOfMonth()->subMonthsNoOverflow($months - 1);
        $bucket = $this->dateBucket('created_at', $tz, $start, Carbon::now($tz)->endOfMonth(), 'month');

        $rows = VoucherTransaction::query()
            ->selectRaw("{$bucket} as bucket")
            ->selectRaw(self::KEPT.' as revenue', $this->keptBindings())
            ->selectRaw('SUM(CASE WHEN type = ? AND '.self::NOT_REVERSED.' THEN -amount ELSE 0 END) as redeemed', [TransactionType::Redemption->value])
            ->where('created_at', '>=', $start->copy()->utc())
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $series = [];
        for ($i = 0, $cursor = $start->copy(); $i < $months; $i++, $cursor->addMonthNoOverflow()) {
            $row = $rows->get($cursor->format('Y-m'));
            $series[] = [
                'month' => $cursor->format('Y-m'),
                'revenue' => (int) ($row->revenue ?? 0),
                'redeemed' => (int) ($row->redeemed ?? 0),
            ];
        }

        return $series;
    }

    /** @return list<array{status: string, count: int, balance: int}> */
    public function statusDistribution(): array
    {
        return array_values(Voucher::query()
            ->select('status', DB::raw('COUNT(*) as count'), DB::raw('COALESCE(SUM(balance), 0) as balance'))
            ->groupBy('status')
            ->get()
            ->map(static fn ($row): array => [
                'status' => $row->status instanceof VoucherStatus ? $row->status->value : (string) $row->status,
                'count' => (int) $row->getAttribute('count'),
                'balance' => (int) $row->getAttribute('balance'),
            ])
            ->all());
    }

    /**
     * Loyalty at a glance (decision 2026-12-20, the overview is loyalty-first): members, visits, rewards, who keeps
     * coming and who stopped, per program, a daily series and the latest stamps. Members are guests (one guest with
     * several programs counts once); only active programs count. Visits are stamp or points bookings.
     *
     * @return array<string, mixed>
     */
    public function loyalty(Restaurant $restaurant, int $days = 30): array
    {
        $tz = $restaurant->timezone;
        $now = Carbon::now($tz);
        $todayStart = $now->copy()->startOfDay()->utc();
        $monthStart = $now->copy()->startOfMonth()->utc();
        $previousMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth()->utc();
        $activeSince = Carbon::now()->subDays(30);

        $programs = LoyaltyProgram::query()->where('status', LoyaltyProgram::STATUS_ACTIVE)->orderBy('created_at')->get();
        $programIds = array_values(array_map('strval', $programs->pluck('id')->all()));

        $cards = static fn () => LoyaltyCard::query()
            ->whereIn('program_id', $programIds)
            ->where('status', LoyaltyCardStatus::Active->value);

        // A guest joins when their first card was made.
        $firstJoins = $cards()->toBase()->selectRaw('customer_id, MIN(created_at) as joined')->groupBy('customer_id');
        $joinedBetween = static fn (Carbon $from, ?Carbon $to): int => (int) DB::query()->fromSub($firstJoins, 'j')
            ->where('joined', '>=', $from)
            ->when($to !== null, static fn ($q) => $q->where('joined', '<', $to))
            ->count();

        $members = (int) $cards()->distinct()->count('customer_id');
        $active = (int) $cards()->where('last_visit_at', '>=', $activeSince)->distinct()->count('customer_id');
        $returning = (int) DB::query()->fromSub(
            $cards()->toBase()->selectRaw('customer_id, SUM(visits) as visits')->groupBy('customer_id'),
            'r',
        )->where('visits', '>=', 2)->count();

        $events = static fn (LoyaltyEventType $type) => LoyaltyEvent::query()
            ->where('type', $type->value)
            ->whereIn('card_id', LoyaltyCard::query()->select('id')->whereIn('program_id', $programIds));

        // Per program: members, this month's visits and rewards, and the guests who could take a reward now.
        $cheapest = LoyaltyReward::query()->whereIn('program_id', $programIds)->where('active', true)
            ->selectRaw('program_id, MIN(cost) as cost')->groupBy('program_id')->pluck('cost', 'program_id');
        $membersPer = $cards()->selectRaw('program_id, COUNT(*) as aggregate')->groupBy('program_id')->pluck('aggregate', 'program_id');
        $perMonth = static fn (LoyaltyEventType $type) => LoyaltyEvent::query()
            ->join('loyalty_cards', 'loyalty_cards.id', '=', 'loyalty_events.card_id')
            ->where('loyalty_events.type', $type->value)
            ->where('loyalty_events.created_at', '>=', $monthStart)
            ->whereIn('loyalty_cards.program_id', $programIds)
            ->selectRaw('loyalty_cards.program_id as program_id, COUNT(*) as aggregate')
            ->groupBy('loyalty_cards.program_id')
            ->pluck('aggregate', 'program_id');
        $visitsPer = $perMonth(LoyaltyEventType::Earn);
        $rewardsPer = $perMonth(LoyaltyEventType::Redeem);

        $programRows = $programs->map(function (LoyaltyProgram $program) use ($cards, $cheapest, $membersPer, $visitsPer, $rewardsPer): array {
            $cost = $cheapest->get($program->id);

            return [
                'id' => $program->id,
                'name' => $program->name,
                'type' => $program->type->value,
                'color' => $program->color,
                'members' => (int) $membersPer->get($program->id, 0),
                'visits_this_month' => (int) $visitsPer->get($program->id, 0),
                'rewards_this_month' => (int) $rewardsPer->get($program->id, 0),
                'reward_ready' => $cost === null ? 0 : $cards()->where('program_id', $program->id)->where('balance', '>=', (int) $cost)->count(),
            ];
        })->values()->all();

        $recent = LoyaltyEvent::query()
            ->with(['card.program', 'card.customer', 'user'])
            ->whereIn('type', [LoyaltyEventType::Earn->value, LoyaltyEventType::Redeem->value, LoyaltyEventType::Welcome->value])
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(static fn (LoyaltyEvent $e): array => [
                'id' => $e->id,
                'type' => $e->type->value,
                'amount' => $e->amount,
                'reward_name' => $e->reward_name,
                'created_at' => $e->created_at->toIso8601String(),
                'card_id' => $e->card_id,
                'program' => ['name' => $e->card->program->name, 'type' => $e->card->program->type->value],
                'guest' => $e->card->customer->first_name,
                'staff' => $e->user?->name,
            ])->values()->all();

        return [
            'members' => $members,
            'new_members_this_month' => $joinedBetween($monthStart, null),
            'new_members_previous_month' => $joinedBetween($previousMonthStart, $monthStart),
            'active_guests' => $active,
            'inactive_guests' => max(0, $members - $active),
            'returning_guests' => $returning,
            'visits_today' => $events(LoyaltyEventType::Earn)->where('created_at', '>=', $todayStart)->count(),
            'visits_this_month' => $events(LoyaltyEventType::Earn)->where('created_at', '>=', $monthStart)->count(),
            'visits_previous_month' => $events(LoyaltyEventType::Earn)->where('created_at', '>=', $previousMonthStart)->where('created_at', '<', $monthStart)->count(),
            'rewards_today' => $events(LoyaltyEventType::Redeem)->where('created_at', '>=', $todayStart)->count(),
            'rewards_this_month' => $events(LoyaltyEventType::Redeem)->where('created_at', '>=', $monthStart)->count(),
            'rewards_ready' => array_sum(array_column($programRows, 'reward_ready')),
            'programs' => $programRows,
            'daily' => $this->loyaltySeries($restaurant, $days, $programIds),
            'recent' => $recent,
        ];
    }

    /**
     * Visits, rewards and new cards per local calendar day for the last $days days (inclusive of today).
     *
     * @param  list<string>  $programIds
     * @return list<array{date: string, visits: int, rewards: int, joined: int}>
     */
    private function loyaltySeries(Restaurant $restaurant, int $days, array $programIds): array
    {
        $tz = $restaurant->timezone;
        $end = Carbon::now($tz)->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();
        $from = $start->copy()->utc();
        $to = $end->copy()->utc();

        $bucket = $this->dateBucket('loyalty_events.created_at', $tz, $start, $end, 'day');
        $events = LoyaltyEvent::query()
            ->join('loyalty_cards', 'loyalty_cards.id', '=', 'loyalty_events.card_id')
            ->whereIn('loyalty_cards.program_id', $programIds)
            ->selectRaw("{$bucket} as bucket")
            ->selectRaw('SUM(CASE WHEN loyalty_events.type = ? THEN 1 ELSE 0 END) as visits', [LoyaltyEventType::Earn->value])
            ->selectRaw('SUM(CASE WHEN loyalty_events.type = ? THEN 1 ELSE 0 END) as rewards', [LoyaltyEventType::Redeem->value])
            ->where('loyalty_events.created_at', '>=', $from)
            ->where('loyalty_events.created_at', '<=', $to)
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $joinBucket = $this->dateBucket('created_at', $tz, $start, $end, 'day');
        $joined = LoyaltyCard::query()
            ->whereIn('program_id', $programIds)
            ->selectRaw("{$joinBucket} as bucket, COUNT(*) as joined")
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->groupBy('bucket')
            ->pluck('joined', 'bucket');

        $series = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $row = $events->get($key);
            $series[] = [
                'date' => $key,
                'visits' => (int) ($row->visits ?? 0),
                'rewards' => (int) ($row->rewards ?? 0),
                'joined' => (int) $joined->get($key, 0),
            ];
        }

        return $series;
    }

    /** Money kept: sales and reloads that were paid (not complimentary) and not reversed, minus refunds paid out. */
    private function salesBetween(Carbon $from, ?Carbon $to): int
    {
        $refunded = (int) Payment::query()
            ->where('direction', PaymentDirection::Out->value)
            ->where('created_at', '>=', $from)
            ->when($to !== null, static fn (Builder $q) => $q->where('created_at', '<', $to))
            ->sum('amount');

        return -$refunded + (int) VoucherTransaction::query()
            ->ofType(TransactionType::Issue, TransactionType::Reload)
            ->notReversed()
            ->whereHas('payment', static fn (Builder $p) => $p->where('method', '!=', PaymentMethod::Complimentary->value))
            ->where('created_at', '>=', $from)
            ->when($to !== null, static fn (Builder $q) => $q->where('created_at', '<', $to))
            ->sum('amount');
    }

    /** @return list<string> */
    private function keptBindings(): array
    {
        return [TransactionType::Issue->value, TransactionType::Reload->value, PaymentMethod::Complimentary->value, TransactionType::Refund->value];
    }

    /**
     * SQL expression grouping a UTC timestamp column into the restaurant's local calendar days or months. Each row
     * is shifted by the UTC offset in force at its own moment (the timezone's transitions between $from and $to,
     * e.g. Europe/Vienna's summer time), so a sale at 00:30 local time stays on its day whatever today's offset is.
     * Offsets and instants come from the timezone database, never from user input.
     */
    private function dateBucket(string $column, string $timezone, Carbon $from, Carbon $to, string $unit): string
    {
        $transitions = (new DateTimeZone($timezone))->getTransitions($from->getTimestamp(), $to->getTimestamp()) ?: [];
        $initial = $transitions === [] ? $from->utcOffset() * 60 : (int) $transitions[0]['offset'];

        $expression = $this->shifted($column, intdiv($initial, 60), $unit);
        if (count($transitions) < 2) {
            return $expression;
        }

        $case = 'CASE';
        $offset = $initial;
        foreach (array_slice($transitions, 1) as $transition) {
            $at = Carbon::createFromTimestampUTC((int) $transition['ts'])->format('Y-m-d H:i:s');
            $case .= " WHEN {$column} < '{$at}' THEN ".$this->shifted($column, intdiv($offset, 60), $unit);
            $offset = (int) $transition['offset'];
        }

        return $case.' ELSE '.$this->shifted($column, intdiv($offset, 60), $unit).' END';
    }

    private function shifted(string $column, int $offset, string $unit): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => $unit === 'month'
                ? "strftime('%Y-%m', {$column}, '".($offset >= 0 ? '+' : '')."{$offset} minutes')"
                : "date({$column}, '".($offset >= 0 ? '+' : '')."{$offset} minutes')",
            'pgsql' => "to_char({$column} + interval '{$offset} minutes', '".($unit === 'month' ? 'YYYY-MM' : 'YYYY-MM-DD')."')",
            default => "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$offset} MINUTE), '".($unit === 'month' ? '%Y-%m' : '%Y-%m-%d')."')",
        };
    }

    /** @return Builder<Voucher> */
    private function sold(): Builder
    {
        return Voucher::query()->where('is_loyalty', false)->whereDoesntHave('transactions', static fn ($q) => $q
            ->where('type', TransactionType::Refund->value)->where('note', 'like', VoucherService::SALE_CANCELLED_NOTE.'%'));
    }
}
