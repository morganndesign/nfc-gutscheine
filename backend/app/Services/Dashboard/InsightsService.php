<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\LoyaltyCardStatus;
use App\Enums\LoyaltyEventType;
use App\Enums\LoyaltyProgramType;
use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\PaymentMethod;
use App\Enums\TransactionType;
use App\Enums\VoucherStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Device;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The figures behind the charts at the top of the dashboard's pages (redesign 2026-12-22). Read only, always for the
 * request's restaurant, amounts in minor units, days in the restaurant's timezone.
 */
final class InsightsService
{
    use BucketsLocalTime;

    /** A voucher nobody has used this long after its sale is worth a reminder. */
    private const UNUSED_DAYS = 60;

    /** The window of every "last 30 days" figure. */
    private const WINDOW = 30;

    public function __construct(private readonly DashboardService $dashboard) {}

    /**
     * The overview: revenue by payment method against the period before, sales and redemptions per day, what became
     * of the sold vouchers, and the four with the highest balance.
     *
     * @return array<string, mixed>
     */
    public function overview(Restaurant $restaurant, int $days, bool $withCustomers): array
    {
        $end = Carbon::now($restaurant->timezone)->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();
        $previous = $start->copy()->subDays($days);

        $methods = $this->revenueByMethod($start, null);
        $sold = $this->dashboard->sold();
        $recent = VoucherTransaction::query()->ofType(TransactionType::Redemption)->notReversed()
            ->where('created_at', '>=', $this->windowStart($restaurant))
            ->selectRaw('COUNT(*) as entries, COALESCE(SUM(-amount), 0) as total')->toBase()->first();

        return [
            'currency' => $restaurant->currency,
            'revenue' => [
                'total' => array_sum($methods),
                'previous' => array_sum($this->revenueByMethod($previous, $start)),
                'by_method' => $methods,
            ],
            'days' => $this->movementsPerDay($restaurant, $start, $end),
            'previous' => $this->movements($previous, $start),
            'funnel' => [
                'sold' => (clone $sold)->count(),
                'used' => (clone $sold)->where('total_redeemed', '>', 0)->count(),
                'half' => (clone $sold)->where('total_redeemed', '>', 0)->whereRaw('balance * 2 < total_loaded')->count(),
                'empty' => (clone $sold)->where('total_redeemed', '>', 0)->where('balance', '<=', 0)->count(),
            ],
            'outstanding' => $this->outstanding(),
            'top_vouchers' => $this->topVouchers($withCustomers),
            'unused' => $this->unusedSummary(),
            'redemptions' => ['count' => (int) ($recent->entries ?? 0), 'amount' => (int) ($recent->total ?? 0)],
        ];
    }

    /**
     * The voucher list: open balance, how much is left on the vouchers, and those never used.
     *
     * @return array<string, mixed>
     */
    public function vouchers(Restaurant $restaurant): array
    {
        $bounds = [[0, 2500], [2500, 5000], [5000, 10000], [10000, null]];
        $buckets = array_map(static function (array $b): array {
            $row = Voucher::query()->outstanding()->where('balance', '>', $b[0])
                ->when($b[1] !== null, static fn (Builder $q) => $q->where('balance', '<=', $b[1]))
                ->selectRaw('COUNT(*) as vouchers, COALESCE(SUM(balance), 0) as total')->toBase()->first();

            return ['from' => $b[0], 'to' => $b[1], 'vouchers' => (int) ($row->vouchers ?? 0), 'balance' => (int) ($row->total ?? 0)];
        }, $bounds);
        $counts = Voucher::query()->toBase()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        // As staff see it: an active voucher without balance is "empty".
        $empty = Voucher::query()->where('status', VoucherStatus::Active->value)->where('balance', '<=', 0)->count();

        return [
            'currency' => $restaurant->currency,
            'outstanding' => $this->outstanding(),
            'buckets' => $buckets,
            'unused' => $this->unusedSummary(),
            'counts' => [
                ...$counts->map(static fn (mixed $count): int => (int) $count)->all(),
                'active' => (int) $counts->get(VoucherStatus::Active->value, 0) - $empty,
                'empty' => $empty,
            ],
        ];
    }

    /**
     * What a filtered list of ledger entries adds up to: value sold, reloaded and redeemed (corrected entries left
     * out, loyalty value shown apart), and a series per day, or per month for more than about three months.
     *
     * @param  Builder<VoucherTransaction>  $query  the list's own query, filters applied
     * @return array<string, mixed>
     */
    public function transactions(Restaurant $restaurant, Builder $query, ?string $from, ?string $to): array
    {
        $tz = $restaurant->timezone;
        $end = $to !== null ? Carbon::parse($to, $tz)->endOfDay() : Carbon::now($tz)->endOfDay();
        $start = $from !== null
            ? Carbon::parse($from, $tz)->startOfDay()
            : $end->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $unit = $start->diffInDays($end) > 100 ? 'month' : 'day';
        // A chart of at most two years; the sums below always cover the whole selection.
        if ($unit === 'month') {
            $start = $start->copy()->startOfMonth()->max($end->copy()->startOfMonth()->subMonthsNoOverflow(23));
        }

        $sale = 'type = ? AND '.DashboardService::NOT_REVERSED.' AND '.DashboardService::PAID;
        $sums = (clone $query)->reorder()->toBase()
            ->selectRaw('COUNT(*) as entries')
            ->selectRaw("SUM(CASE WHEN {$sale} THEN amount ELSE 0 END) as sold", [TransactionType::Issue->value, PaymentMethod::Complimentary->value])
            ->selectRaw("SUM(CASE WHEN {$sale} THEN amount ELSE 0 END) as reloaded", [TransactionType::Reload->value, PaymentMethod::Complimentary->value])
            ->selectRaw('SUM(CASE WHEN type IN (?, ?) AND '.DashboardService::NOT_REVERSED.' AND NOT '.DashboardService::PAID.' THEN amount ELSE 0 END) as gifted', [TransactionType::Issue->value, TransactionType::Reload->value, PaymentMethod::Complimentary->value])
            ->selectRaw('SUM(CASE WHEN type = ? AND '.DashboardService::NOT_REVERSED.' THEN -amount ELSE 0 END) as redeemed', [TransactionType::Redemption->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN -amount ELSE 0 END) as refunded', [TransactionType::Refund->value])
            ->first();

        $bucket = $this->dateBucket('created_at', $tz, $start, $end, $unit);
        $rows = (clone $query)->reorder()->toBase()
            ->selectRaw("{$bucket} as bucket")
            ->selectRaw('SUM(CASE WHEN type IN (?, ?) AND '.DashboardService::NOT_REVERSED.' AND '.DashboardService::PAID.' THEN amount ELSE 0 END) as money_in', [TransactionType::Issue->value, TransactionType::Reload->value, PaymentMethod::Complimentary->value])
            ->selectRaw('SUM(CASE WHEN type = ? AND '.DashboardService::NOT_REVERSED.' THEN -amount ELSE 0 END) as money_out', [TransactionType::Redemption->value])
            ->where('created_at', '>=', $start->copy()->utc())
            ->where('created_at', '<=', $end->copy()->utc())
            ->groupBy('bucket')->get()->keyBy('bucket');

        $series = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $unit === 'month' ? $cursor->addMonthNoOverflow() : $cursor->addDay()) {
            $key = $cursor->format($unit === 'month' ? 'Y-m' : 'Y-m-d');
            $row = $rows->get($key);
            $series[] = ['date' => $key, 'in' => (int) ($row->money_in ?? 0), 'out' => (int) ($row->money_out ?? 0)];
        }

        return [
            'currency' => $restaurant->currency,
            'count' => (int) ($sums->entries ?? 0),
            'sold' => (int) ($sums->sold ?? 0),
            'reloaded' => (int) ($sums->reloaded ?? 0),
            'gifted' => (int) ($sums->gifted ?? 0),
            'redeemed' => (int) ($sums->redeemed ?? 0),
            'refunded' => (int) ($sums->refunded ?? 0),
            'unit' => $unit,
            'series' => $series,
        ];
    }

    /**
     * The guests: who came most often in the last 30 days, on which days, and who stayed away.
     *
     * @return array<string, mixed>
     */
    public function customers(Restaurant $restaurant): array
    {
        $since = $this->windowStart($restaurant);
        $programs = $this->activePrograms()->modelKeys();

        $top = $this->visits($programs)
            ->where('loyalty_events.created_at', '>=', $since)
            ->selectRaw('loyalty_cards.customer_id as customer_id, COUNT(*) as visits')
            ->groupBy('loyalty_cards.customer_id')
            ->orderByDesc('visits')->orderBy('loyalty_cards.customer_id')
            ->limit(5)->pluck('visits', 'customer_id');
        $names = Customer::query()->whereIn('id', $top->keys())->get()->keyBy('id');

        return [
            'top' => $top->map(static fn (mixed $visits, string $id): array => [
                'id' => $id,
                'name' => $names->get($id)?->full_name,
                'visits' => (int) $visits,
            ])->values()->all(),
            'days' => $this->visitsPerDay($restaurant, $programs),
            'inactive' => $this->guests($this->inactive($programs)),
        ];
    }

    /**
     * The loyalty cards: how full they are, whose reward waits, today's stamps, and a summary per program.
     *
     * @return array<string, mixed>
     */
    public function loyalty(Restaurant $restaurant, ?string $programId): array
    {
        $programs = $this->activePrograms();
        $chosen = $programs->when($programId !== null, static fn (Collection $c) => $c->where('id', $programId));
        $goals = $this->goals($programs);
        $todayStart = Carbon::now($restaurant->timezone)->startOfDay()->utc();

        $fill = [0, 0, 0, 0, 0];
        $ready = [];
        $perProgram = [];
        foreach ($programs as $program) {
            $goal = $goals->get($program->id);
            $cards = LoyaltyCard::query()->where('program_id', $program->id)->where('status', LoyaltyCardStatus::Active->value);
            $members = (clone $cards)->count();
            $average = (int) round((float) (clone $cards)->avg('balance'));
            $waiting = $goal === null ? 0 : (clone $cards)->where('balance', '>=', $goal['reward'])->count();
            $perProgram[] = ['id' => $program->id, 'members' => $members, 'average' => $average, 'reward_ready' => $waiting];
            if ($goal === null || ! $chosen->contains('id', $program->id)) {
                continue;
            }
            $full = $goal['full'];
            $row = (clone $cards)->toBase()
                ->selectRaw('SUM(CASE WHEN balance * 100 < ? THEN 1 ELSE 0 END) as b0', [$full * 25])
                ->selectRaw('SUM(CASE WHEN balance * 100 >= ? AND balance * 100 < ? THEN 1 ELSE 0 END) as b1', [$full * 25, $full * 50])
                ->selectRaw('SUM(CASE WHEN balance * 100 >= ? AND balance * 100 < ? THEN 1 ELSE 0 END) as b2', [$full * 50, $full * 80])
                ->selectRaw('SUM(CASE WHEN balance * 100 >= ? AND balance < ? THEN 1 ELSE 0 END) as b3', [$full * 80, $full])
                ->selectRaw('SUM(CASE WHEN balance >= ? THEN 1 ELSE 0 END) as b4', [$full])
                ->first();
            foreach ($fill as $i => $count) {
                $fill[$i] = $count + (int) ($row->{'b'.$i} ?? 0);
            }
            $ready[] = (clone $cards)->where('balance', '>=', $goal['reward'])->select('customer_id');
        }

        $chosenIds = array_values(array_map('strval', $chosen->pluck('id')->all()));
        $events = static fn (LoyaltyEventType $type, Carbon $from): Builder => LoyaltyEvent::query()
            ->where('type', $type->value)->where('created_at', '>=', $from)
            ->whereIn('card_id', LoyaltyCard::query()->select('id')->whereIn('program_id', $chosenIds));

        return [
            'fill' => $fill,
            'ready' => $this->guests($ready),
            'rewards' => $events(LoyaltyEventType::Redeem, $this->windowStart($restaurant))->count(),
            'today' => [
                'visits' => $events(LoyaltyEventType::Earn, $todayStart)->count(),
                'stamps' => (int) $events(LoyaltyEventType::Earn, $todayStart)
                    ->whereIn('card_id', LoyaltyCard::query()->select('id')->whereIn('program_id', LoyaltyProgram::query()->select('id')->where('type', LoyaltyProgramType::Stamps->value)))
                    ->sum('amount'),
                'rewards' => $events(LoyaltyEventType::Redeem, $todayStart)->count(),
            ],
            'programs' => $perProgram,
        ];
    }

    /**
     * The team, last 30 days: value sold per person (money kept, like the revenue) and when the bookings happen.
     *
     * @return array<string, mixed>
     */
    public function team(Restaurant $restaurant): array
    {
        $since = $this->windowStart($restaurant);
        $now = Carbon::now();
        $money = VoucherTransaction::query()->whereNotNull('user_id')->where('created_at', '>=', $since)->toBase()
            ->selectRaw('user_id, COUNT(*) as entries')
            ->selectRaw(DashboardService::KEPT.' as sold', DashboardService::keptBindings())
            ->groupBy('user_id')->get()->keyBy('user_id');
        $stamps = LoyaltyEvent::query()->whereNotNull('user_id')->where('created_at', '>=', $since)->toBase()
            ->selectRaw('user_id, COUNT(*) as entries')->groupBy('user_id')->pluck('entries', 'user_id');

        $people = User::query()->where('restaurant_id', $restaurant->getKey())
            ->whereIn('id', $money->keys()->merge($stamps->keys())->unique()->values())
            ->get(['id', 'name'])
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'sold' => (int) ($money->get($u->id)->sold ?? 0),
                'bookings' => (int) ($money->get($u->id)->entries ?? 0) + (int) $stamps->get($u->id, 0),
            ])
            ->sort(static fn (array $a, array $b): int => [$b['sold'], $b['bookings'], $a['name']] <=> [$a['sold'], $a['bookings'], $b['name']])
            ->values()->all();

        $bucket = $this->dateBucket('created_at', $restaurant->timezone, $since, $now, 'hour');
        $hours = array_fill(0, 24, 0);
        foreach ([VoucherTransaction::query(), LoyaltyEvent::query()->whereNotNull('user_id')] as $query) {
            foreach ($query->where('created_at', '>=', $since)->toBase()->selectRaw("{$bucket} as bucket, COUNT(*) as entries")->groupBy('bucket')->pluck('entries', 'bucket') as $hour => $entries) {
                $hours[(int) $hour] += (int) $entries;
            }
        }

        return ['currency' => $restaurant->currency, 'people' => $people, 'hours' => $hours];
    }

    /**
     * Bookings per device in the last 30 days (vouchers and loyalty).
     *
     * @return list<array{id: string, bookings: int}>
     */
    public function devices(Restaurant $restaurant): array
    {
        $since = $this->windowStart($restaurant);
        $count = static fn (Builder $query): Collection => $query->whereNotNull('device_id')->where('created_at', '>=', $since)->toBase()
            ->selectRaw('device_id, COUNT(*) as entries')->groupBy('device_id')->pluck('entries', 'device_id');
        $money = $count(VoucherTransaction::query());
        $stamps = $count(LoyaltyEvent::query());

        return array_values(Device::query()->pluck('id')->map(static fn (mixed $id): array => [
            'id' => (string) $id,
            'bookings' => (int) $money->get((string) $id, 0) + (int) $stamps->get((string) $id, 0),
        ])->all());
    }

    /**
     * Audit entries of the last 30 days per area (the part of the action before the dot).
     *
     * @return array{total: int, areas: array<string, int>}
     */
    public function audit(Restaurant $restaurant): array
    {
        $areas = [];
        $actions = AuditLog::query()->where('created_at', '>=', $this->windowStart($restaurant))->toBase()
            ->selectRaw('action, COUNT(*) as entries')->groupBy('action')->pluck('entries', 'action');
        foreach ($actions as $action => $entries) {
            $area = explode('.', (string) $action, 2)[0];
            $areas[$area] = ($areas[$area] ?? 0) + (int) $entries;
        }
        arsort($areas);

        return ['total' => array_sum($areas), 'areas' => $areas];
    }

    /**
     * Vouchers with a balance that nobody has used since their sale, 60 days ago or longer.
     *
     * @param  Builder<Voucher>  $query
     * @return Builder<Voucher>
     */
    public static function unused(Builder $query): Builder
    {
        return $query->where('status', VoucherStatus::Active->value)
            ->where('balance', '>', 0)
            ->where('total_redeemed', 0)
            ->where('created_at', '<', Carbon::now()->subDays(self::UNUSED_DAYS));
    }

    /** @return array{vouchers: int, balance: int} */
    private function unusedSummary(): array
    {
        $row = self::unused(Voucher::query())->selectRaw('COUNT(*) as vouchers, COALESCE(SUM(balance), 0) as total')->toBase()->first();

        return ['vouchers' => (int) ($row->vouchers ?? 0), 'balance' => (int) ($row->total ?? 0)];
    }

    /**
     * Open balance, and where the guests carry it: on their Wallet card, a plastic card or a printed QR code.
     *
     * @return array{vouchers: int, balance: int, media: list<array{medium: string, vouchers: int, balance: int}>}
     */
    private function outstanding(): array
    {
        $has = static fn (MediumType $type): string => 'EXISTS (SELECT 1 FROM media m WHERE m.voucher_id = vouchers.id AND m.status = \''
            .MediumStatus::Active->value.'\' AND m.type = \''.$type->value.'\')';
        $medium = 'CASE WHEN '.$has(MediumType::Wallet)." THEN 'wallet' WHEN ".$has(MediumType::NfcCard)." THEN 'nfc_card' ELSE 'printable_qr' END";
        $rows = Voucher::query()->outstanding()->toBase()
            ->selectRaw("{$medium} as medium, COUNT(*) as vouchers, SUM(balance) as total")
            ->groupBy('medium')->get()
            ->map(static fn (object $r): array => ['medium' => (string) $r->medium, 'vouchers' => (int) $r->vouchers, 'balance' => (int) $r->total])
            ->sortByDesc('balance')->values()->all();

        return ['vouchers' => array_sum(array_column($rows, 'vouchers')), 'balance' => array_sum(array_column($rows, 'balance')), 'media' => array_values($rows)];
    }

    /** @return list<array<string, mixed>> */
    private function topVouchers(bool $withCustomers): array
    {
        $vouchers = Voucher::query()->outstanding()->where('status', VoucherStatus::Active->value)
            ->with('customer')->orderByDesc('balance')->orderByDesc('created_at')->limit(4)->get();
        $media = Medium::query()->whereIn('voucher_id', $vouchers->modelKeys())->where('status', MediumStatus::Active->value)
            ->get(['voucher_id', 'type'])->groupBy('voucher_id');

        return array_values($vouchers->map(static function (Voucher $v) use ($media, $withCustomers): array {
            $types = ($media->get($v->id) ?? collect())->map(static fn (Medium $m): string => $m->type->value);

            return [
                'id' => $v->id,
                'last4' => substr($v->voucher_number, -4),
                'balance' => $v->balance,
                'medium' => $types->first(static fn (string $t): bool => $t !== MediumType::PrintableQr->value) ?? MediumType::PrintableQr->value,
                'customer' => $withCustomers ? $v->customer?->full_name : null,
                'recipient_name' => $withCustomers ? $v->recipient_name : null,
                'created_at' => $v->created_at->toIso8601String(),
            ];
        })->all());
    }

    /**
     * Money kept per payment method (paid sales and reloads that stand, minus refunds), as in the revenue KPI.
     *
     * @return array<string, int>
     */
    private function revenueByMethod(Carbon $from, ?Carbon $to): array
    {
        $rows = VoucherTransaction::query()
            ->where('created_at', '>=', $from->copy()->utc())
            ->when($to !== null, static fn (Builder $q) => $q->where('created_at', '<', $to?->copy()->utc()))
            ->toBase()
            ->selectRaw('(SELECT p.method FROM payments p WHERE p.id = voucher_transactions.payment_id) as method')
            ->selectRaw(DashboardService::KEPT.' as kept', DashboardService::keptBindings())
            ->groupBy('method')->get();

        $methods = [];
        foreach ($rows as $row) {
            if ((int) $row->kept !== 0) {
                $methods[(string) ($row->method ?? 'other')] = (int) $row->kept;
            }
        }

        return $methods;
    }

    /** @return list<array{date: string, sales: int, redemptions: int}> */
    private function movementsPerDay(Restaurant $restaurant, Carbon $start, Carbon $end): array
    {
        $bucket = $this->dateBucket('created_at', $restaurant->timezone, $start, $end, 'day');
        $rows = $this->countMovements($start, null)->selectRaw("{$bucket} as bucket")->groupBy('bucket')->toBase()->get()->keyBy('bucket');

        $series = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $row = $rows->get($day->format('Y-m-d'));
            $series[] = ['date' => $day->format('Y-m-d'), 'sales' => (int) ($row->sales ?? 0), 'redemptions' => (int) ($row->redemptions ?? 0)];
        }

        return $series;
    }

    /** @return array{sales: int, redemptions: int} */
    private function movements(Carbon $from, Carbon $to): array
    {
        $row = $this->countMovements($from, $to)->toBase()->first();

        return ['sales' => (int) ($row->sales ?? 0), 'redemptions' => (int) ($row->redemptions ?? 0)];
    }

    /**
     * Paid sales and reloads, and redemptions, that were not corrected.
     *
     * @return Builder<VoucherTransaction>
     */
    private function countMovements(Carbon $from, ?Carbon $to): Builder
    {
        return VoucherTransaction::query()
            ->selectRaw('SUM(CASE WHEN type IN (?, ?) AND '.DashboardService::NOT_REVERSED.' AND '.DashboardService::PAID.' THEN 1 ELSE 0 END) as sales', [TransactionType::Issue->value, TransactionType::Reload->value, PaymentMethod::Complimentary->value])
            ->selectRaw('SUM(CASE WHEN type = ? AND '.DashboardService::NOT_REVERSED.' THEN 1 ELSE 0 END) as redemptions', [TransactionType::Redemption->value])
            ->where('created_at', '>=', $from->copy()->utc())
            ->when($to !== null, static fn (Builder $q) => $q->where('created_at', '<', $to?->copy()->utc()));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, LoyaltyProgram> */
    private function activePrograms(): \Illuminate\Database\Eloquent\Collection
    {
        return LoyaltyProgram::query()->where('status', LoyaltyProgram::STATUS_ACTIVE)->orderBy('created_at')->get();
    }

    /**
     * Per program, what a full card needs and what the cheapest reward costs; programs without a reward to reach
     * are left out.
     *
     * @param  Collection<int, LoyaltyProgram>  $programs
     * @return Collection<string, array{full: int, reward: int}>
     */
    private function goals(Collection $programs): Collection
    {
        $cheapest = LoyaltyReward::query()->whereIn('program_id', $programs->pluck('id'))->where('active', true)
            ->selectRaw('program_id, MIN(cost) as cost')->groupBy('program_id')->pluck('cost', 'program_id');

        return $programs->mapWithKeys(static function (LoyaltyProgram $p) use ($cheapest): array {
            $cost = (int) $cheapest->get($p->id, 0);
            $full = (int) ($p->stamps_required ?? 0) ?: $cost;

            return $full > 0 ? [$p->id => ['full' => $full, 'reward' => $cost ?: $full]] : [];
        });
    }

    /**
     * @param  array<int, mixed>  $programs
     * @return Builder<LoyaltyEvent>
     */
    private function visits(array $programs): Builder
    {
        return LoyaltyEvent::query()
            ->join('loyalty_cards', 'loyalty_cards.id', '=', 'loyalty_events.card_id')
            ->where('loyalty_events.type', LoyaltyEventType::Earn->value)
            ->whereIn('loyalty_cards.program_id', $programs);
    }

    /**
     * @param  array<int, mixed>  $programs
     * @return list<array{date: string, visits: int}>
     */
    private function visitsPerDay(Restaurant $restaurant, array $programs): array
    {
        $end = Carbon::now($restaurant->timezone)->endOfDay();
        $start = $end->copy()->subDays(self::WINDOW - 1)->startOfDay();
        $bucket = $this->dateBucket('loyalty_events.created_at', $restaurant->timezone, $start, $end, 'day');
        $rows = $this->visits($programs)->where('loyalty_events.created_at', '>=', $start->copy()->utc())
            ->selectRaw("{$bucket} as bucket, COUNT(*) as visits")->groupBy('bucket')->pluck('visits', 'bucket');

        $series = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $series[] = ['date' => $day->format('Y-m-d'), 'visits' => (int) $rows->get($day->format('Y-m-d'), 0)];
        }

        return $series;
    }

    /**
     * Guests with an active card who were not here for 30 days, on any of their cards.
     *
     * @param  array<int, mixed>  $programs
     * @return list<Builder<LoyaltyCard>>
     */
    private function inactive(array $programs): array
    {
        return [LoyaltyCard::query()->select('customer_id')->whereIn('program_id', $programs)
            ->where('status', LoyaltyCardStatus::Active->value)
            ->groupBy('customer_id')
            // Joined but never came: counts from the day they joined.
            ->havingRaw('MAX(COALESCE(last_visit_at, created_at)) < ?', [Carbon::now()->subDays(self::WINDOW)->format('Y-m-d H:i:s')])];
    }

    /**
     * How many guests the queries (each selecting customer_id) find together, and three of their names.
     *
     * @param  list<Builder<LoyaltyCard>>  $queries
     * @return array{count: int, names: list<string>}
     */
    private function guests(array $queries): array
    {
        if ($queries === []) {
            return ['count' => 0, 'names' => []];
        }
        $found = Customer::query()->whereNull('anonymized_at')->where(static function (Builder $q) use ($queries): void {
            foreach ($queries as $query) {
                $q->orWhereIn('id', $query);
            }
        });

        return [
            'count' => (clone $found)->count(),
            'names' => array_values(array_filter($found->orderBy('first_name')->orderBy('id')->limit(3)->get()
                ->map(static fn (Customer $c): string => trim((string) $c->full_name))->all())),
        ];
    }

    private function windowStart(Restaurant $restaurant): Carbon
    {
        return Carbon::now($restaurant->timezone)->startOfDay()->subDays(self::WINDOW - 1)->utc();
    }
}
