"use client"

import { useState } from "react"
import dynamic from "next/dynamic"
import Link from "next/link"
import { ArrowDownRight, ArrowRight, CalendarClock, Euro, Gift, Plus, Receipt, ScanLine, Star, Ticket, UserPlus, Users, Wallet } from "lucide-react"
import { GettingStarted } from "@/components/dashboard/getting-started"
import { PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { StatCard } from "@/components/common/stat-card"
import { EmptyState } from "@/components/common/empty-state"
import { StatusBreakdown } from "@/components/charts/status-breakdown"
import { TransactionTypeIcon } from "@/components/vouchers/transaction-type"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Button } from "@/components/ui/button"
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Skeleton } from "@/components/ui/skeleton"
import { Segmented } from "@/components/common/segmented"
import { useDashboardCharts, useDashboardStats, useRecentActivity } from "@/lib/api/hooks"
import { useLoyaltyOverview } from "@/lib/api/loyalty"
import type { LoyaltyOverview } from "@/lib/api/types"
import { loyaltyAmount } from "@/components/loyalty/units"
import { useAuth } from "@/lib/auth"
import { formatRelative } from "@/lib/format"
import { formatMoney, formatSignedMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

// Recharts is the heaviest dependency of the app: load it after the KPIs so the numbers appear first.
const SalesChart = dynamic(() => import("@/components/charts/sales-chart").then((m) => m.SalesChart), {
  ssr: false,
  loading: () => <Skeleton className="h-64 w-full" />,
})
const LoyaltyChart = dynamic(() => import("@/components/charts/loyalty-chart").then((m) => m.LoyaltyChart), {
  ssr: false,
  loading: () => <Skeleton className="h-64 w-full" />,
})
const MonthlyRevenueChart = dynamic(() => import("@/components/charts/monthly-revenue-chart").then((m) => m.MonthlyRevenueChart), {
  ssr: false,
  loading: () => <Skeleton className="h-56 w-full" />,
})

function Trend({ current, previous }: { current: number; previous: number }) {
  const t = useT()
  if (previous <= 0) return <span>{t("dashboard.trend.noPrevious")}</span>
  const change = ((current - previous) / previous) * 100
  const up = change >= 0
  return (
    <span>
      <span className={up ? "text-emerald-700 dark:text-emerald-400" : "text-red-600 dark:text-red-400"}>
        {up ? "▲" : "▼"} {Math.abs(change).toFixed(0)}%
      </span>{" "}
      {t("dashboard.trend.vsLastMonth")}
    </span>
  )
}

/** The four voucher figures: guests' money, sales, redemptions, vouchers sold. */
function VoucherKpis() {
  const { user } = useAuth()
  const stats = useDashboardStats()
  const currency = user?.restaurant?.currency ?? "EUR"
  const s = stats.data
  const t = useT()
  return (
    <>
      {/* No figures rather than wrong ones: "0 € outstanding" while the server is unreachable would be false. */}
      {stats.error && !s ? (
        <QueryError error={stats.error} onRetry={() => void stats.refetch()} />
      ) : (
        <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
          <StatCard
            label={t("dashboard.outstanding")}
            icon={Wallet}
            loading={stats.isLoading}
            value={formatMoney(s?.outstanding_balance, currency)}
            hint={s ? t("dashboard.outstandingHint", { count: s.outstanding_vouchers }) : null}
          />
          <StatCard
            label={t("dashboard.revenueMonth")}
            icon={Euro}
            loading={stats.isLoading}
            value={formatMoney(s?.monthly_revenue, currency)}
            hint={s ? <Trend current={s.monthly_revenue} previous={s.previous_month_revenue} /> : null}
          />
          <StatCard
            label={t("dashboard.redeemedMonth")}
            icon={ArrowDownRight}
            loading={stats.isLoading}
            value={formatMoney(s?.monthly_redeemed, currency)}
            hint={s ? t("dashboard.redeemedToday", { amount: formatMoney(s.today_redeemed, currency) }) : null}
          />
          <StatCard
            label={t("dashboard.vouchersSold")}
            icon={Ticket}
            loading={stats.isLoading}
            value={s?.vouchers_sold ?? 0}
            hint={s ? t("dashboard.vouchersSoldHint", { month: s.vouchers_sold_this_month, empty: s.vouchers_empty }) : null}
          />
        </div>
      )}
    </>
  )
}

/** The latest voucher bookings. */
function VoucherActivity() {
  const { can } = useAuth()
  const activity = useRecentActivity(8)
  const t = useT()
  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("dashboard.activity.title")}</CardTitle>
        {can("transactions.view") ? (
          <CardAction>
            <Button variant="ghost" size="sm" asChild>
              <Link href="/transactions">
                {t("dashboard.activity.viewAll")} <ArrowRight />
              </Link>
            </Button>
          </CardAction>
        ) : null}
      </CardHeader>
      <CardContent className="px-2">
        {activity.isLoading ? (
          <div className="space-y-3 px-2">
            {Array.from({ length: 5 }).map((_, i) => (
              <Skeleton key={i} className="h-10 w-full" />
            ))}
          </div>
        ) : activity.error && !activity.data ? (
          <QueryError error={activity.error} onRetry={() => void activity.refetch()} />
        ) : activity.data?.length ? (
          <ul>
            {activity.data.map((tx) => (
              <li key={tx.id}>
                <Link href={tx.voucher ? `/vouchers/${tx.voucher.id}` : "#"} className="hover:bg-muted flex items-center gap-3 rounded-lg px-2 py-2">
                  <TransactionTypeIcon type={tx.type} />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{t(`ops.txType.${tx.type}` as MessageKey)}</p>
                    <p className="text-muted-foreground truncate text-xs">
                      ••{tx.voucher?.voucher_number.slice(-4)} · {tx.user?.name ?? tx.device?.name ?? t("ops.system")} · {formatRelative(tx.created_at)}
                    </p>
                  </div>
                  <span
                    className={`tabular text-sm font-medium ${tx.amount > 0 ? "text-emerald-700 dark:text-emerald-400" : ""} ${tx.reversed ? "line-through opacity-60" : ""}`}
                  >
                    {formatSignedMoney(tx.amount, tx.currency)}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        ) : (
          <EmptyState icon={Receipt} title={t("dashboard.activity.emptyTitle")} description={t("dashboard.activity.emptyDescription")} />
        )}
      </CardContent>
    </Card>
  )
}

/** Money kept per month over the last year. */
function MonthlyCard() {
  const { user } = useAuth()
  const charts = useDashboardCharts(30)
  const currency = user?.restaurant?.currency ?? "EUR"
  const t = useT()
  return (
    <Card className="lg:col-span-2">
      <CardHeader>
        <CardTitle>{t("dashboard.monthly.title")}</CardTitle>
        <CardDescription>{t("dashboard.monthly.description")}</CardDescription>
      </CardHeader>
      <CardContent>{charts.data ? <MonthlyRevenueChart data={charts.data.monthly} currency={currency} /> : <Skeleton className="h-56 w-full" />}</CardContent>
    </Card>
  )
}

function DashboardHeader({ loyalty }: { loyalty: boolean }) {
  const { user, can } = useAuth()
  const t = useT()
  const hour = new Date().getHours()
  const greeting: MessageKey = hour < 12 ? "dashboard.greeting.morning" : hour < 18 ? "dashboard.greeting.afternoon" : "dashboard.greeting.evening"
  const sell = can("vouchers.sell") && !!user?.modules.includes("vouchers")
  const stamp = loyalty && can("loyalty.stamp")
  return (
    <PageHeader
      title={t("nav.dashboard")}
      description={t(greeting, { name: user?.name.split(" ")[0] ?? "" })}
      actions={
        stamp || sell ? (
          <div className="flex flex-wrap gap-2">
            {sell ? (
              <Button asChild variant={stamp ? "outline" : "default"}>
                <Link href="/vouchers/new">
                  <Plus /> {t("dashboard.sellVoucher")}
                </Link>
              </Button>
            ) : null}
            {stamp ? (
              <Button asChild>
                <Link href="/loyalty/scan">
                  <ScanLine /> {t("overview.stamp")}
                </Link>
              </Button>
            ) : null}
          </div>
        ) : null
      }
    />
  )
}

/** Overview with loyalty on (decision 2026-12-20): guests and stamps first, the money on the card below. */
function LoyaltyDashboard() {
  const { user, can } = useAuth()
  const t = useT()
  const [days, setDays] = useState<7 | 30 | 90>(30)
  const overview = useLoyaltyOverview(days)
  const o = overview.data
  const vouchers = !!user?.modules.includes("vouchers")

  return (
    <div className="space-y-8">
      <DashboardHeader loyalty />

      {overview.error && !o ? (
        <QueryError error={overview.error} onRetry={() => void overview.refetch()} />
      ) : (
        <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
          <StatCard
            label={t("overview.members")}
            icon={Users}
            loading={overview.isLoading}
            value={o?.members ?? 0}
            hint={o ? t("overview.membersHint", { count: o.new_members_this_month }) : null}
          />
          <StatCard
            label={t("overview.visits")}
            icon={Star}
            loading={overview.isLoading}
            value={o?.visits_this_month ?? 0}
            hint={
              o ? (
                <span>
                  {t("overview.visitsToday", { count: o.visits_today })} · <Trend current={o.visits_this_month} previous={o.visits_previous_month} />
                </span>
              ) : null
            }
          />
          <StatCard
            label={t("overview.rewards")}
            icon={Gift}
            loading={overview.isLoading}
            value={o?.rewards_this_month ?? 0}
            hint={o ? t("overview.rewardsHint", { count: o.rewards_ready }) : null}
          />
          <StatCard
            label={t("overview.activeGuests")}
            icon={UserPlus}
            loading={overview.isLoading}
            value={o?.active_guests ?? 0}
            hint={o ? t("overview.activeHint", { count: o.inactive_guests }) : null}
          />
        </div>
      )}

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>{t("overview.chart.title")}</CardTitle>
            <CardDescription>{t("overview.chart.description")}</CardDescription>
            <CardAction>
              <Segmented
                label={t("dashboard.period")}
                value={String(days) as "7" | "30" | "90"}
                onChange={(v) => setDays(Number(v) as 7 | 30 | 90)}
                options={[
                  { value: "7", label: t("dashboard.periodDays", { days: 7 }) },
                  { value: "30", label: t("dashboard.periodDays", { days: 30 }) },
                  { value: "90", label: t("dashboard.periodDays", { days: 90 }) },
                ]}
              />
            </CardAction>
          </CardHeader>
          <CardContent>{o ? <LoyaltyChart data={o.daily} /> : <Skeleton className="h-64 w-full" />}</CardContent>
        </Card>

        <RecentStamps overview={o} loading={overview.isLoading} />
      </div>

      <ProgramsCard overview={o} loading={overview.isLoading} manage={can("loyalty.manage")} />

      {vouchers ? (
        <section className="space-y-4" aria-labelledby="overview-money">
          <div>
            <h2 id="overview-money" className="text-base font-semibold">
              {t("overview.money.title")}
            </h2>
            <p className="text-muted-foreground text-sm">{t("overview.money.description")}</p>
          </div>
          <VoucherKpis />
          <div className="grid gap-4 lg:grid-cols-3">
            <MonthlyCard />
            <VoucherActivity />
          </div>
        </section>
      ) : null}
    </div>
  )
}

function ProgramsCard({ overview, loading, manage }: { overview?: LoyaltyOverview; loading: boolean; manage: boolean }) {
  const t = useT()
  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("overview.programs.title")}</CardTitle>
        <CardDescription>{t("overview.programs.description")}</CardDescription>
      </CardHeader>
      <CardContent>
        {loading || !overview ? (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-24 rounded-xl" />
            ))}
          </div>
        ) : overview.programs.length ? (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {overview.programs.map((p) => (
              <Link key={p.id} href={`/loyalty/programs/${p.id}`} className="hover:bg-muted flex min-w-0 gap-3 rounded-xl border p-4">
                <span className="mt-1 size-3 shrink-0 rounded-full" style={{ background: p.color }} aria-hidden />
                <div className="min-w-0 flex-1 space-y-1">
                  <p className="truncate text-sm font-medium">{p.name}</p>
                  <p className="text-muted-foreground text-xs">
                    {t(p.type === "points" ? "loyalty.type.points" : "loyalty.type.stamps")} · {t("overview.programs.members", { count: p.members })}
                  </p>
                  <p className="text-muted-foreground text-xs">{t("overview.programs.line", { visits: p.visits_this_month, rewards: p.rewards_this_month })}</p>
                  {p.reward_ready > 0 ? (
                    <p className="text-xs font-medium text-emerald-700 dark:text-emerald-400">{t("overview.programs.ready", { count: p.reward_ready })}</p>
                  ) : null}
                </div>
              </Link>
            ))}
          </div>
        ) : (
          <EmptyState
            icon={Star}
            title={t("overview.programs.emptyTitle")}
            description={t("overview.programs.emptyDescription")}
            action={
              manage ? (
                <Button asChild>
                  <Link href="/loyalty/programs/new">
                    <Plus /> {t("overview.programs.create")}
                  </Link>
                </Button>
              ) : undefined
            }
          />
        )}
      </CardContent>
    </Card>
  )
}

function RecentStamps({ overview, loading }: { overview?: LoyaltyOverview; loading: boolean }) {
  const t = useT()
  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("overview.recent.title")}</CardTitle>
        <CardAction>
          <Button variant="ghost" size="sm" asChild>
            <Link href="/loyalty">
              {t("overview.recent.viewAll")} <ArrowRight />
            </Link>
          </Button>
        </CardAction>
      </CardHeader>
      <CardContent className="px-2">
        {loading || !overview ? (
          <div className="space-y-3 px-2">
            {Array.from({ length: 5 }).map((_, i) => (
              <Skeleton key={i} className="h-10 w-full" />
            ))}
          </div>
        ) : overview.recent.length ? (
          <ul>
            {overview.recent.map((e) => {
              const guest = e.guest ?? t("overview.recent.guest")
              const Icon = e.type === "redeem" ? Gift : e.type === "welcome" ? UserPlus : Star
              const title =
                e.type === "redeem"
                  ? t("overview.recent.redeem", { reward: e.reward_name ?? t("overview.chart.rewards"), guest })
                  : e.type === "welcome"
                    ? t("overview.recent.welcome", { guest })
                    : t("overview.recent.earn", { amount: loyaltyAmount(t, e.program.type, e.amount), guest })
              return (
                <li key={e.id}>
                  <Link href={`/loyalty/cards/${e.card_id}`} className="hover:bg-muted flex items-center gap-3 rounded-lg px-2 py-2">
                    <span
                      className={`flex size-8 shrink-0 items-center justify-center rounded-full ${e.type === "redeem" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400" : "bg-muted"}`}
                    >
                      <Icon className="size-4" aria-hidden />
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-sm font-medium">{title}</p>
                      <p className="text-muted-foreground truncate text-xs">
                        {e.program.name}
                        {e.staff ? ` · ${e.staff}` : ""} · {formatRelative(e.created_at)}
                      </p>
                    </div>
                  </Link>
                </li>
              )
            })}
          </ul>
        ) : (
          <EmptyState icon={Receipt} title={t("overview.recent.emptyTitle")} description={t("overview.recent.emptyDescription")} />
        )}
      </CardContent>
    </Card>
  )
}

/** Overview without loyalty: the voucher dashboard as before. */
function VoucherDashboard() {
  const { user } = useAuth()
  const [days, setDays] = useState<7 | 30 | 90>(30)
  const stats = useDashboardStats()
  const charts = useDashboardCharts(days)
  const currency = user?.restaurant?.currency ?? "EUR"
  const s = stats.data
  const t = useT()

  return (
    <div className="space-y-8">
      <DashboardHeader loyalty={false} />

      {s && s.vouchers_sold === 0 ? <GettingStarted /> : null}

      <VoucherKpis />
      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>{t("dashboard.sales.title")}</CardTitle>
            <CardDescription>{t("dashboard.sales.description")}</CardDescription>
            <CardAction>
              <Segmented
                label={t("dashboard.period")}
                value={String(days) as "7" | "30" | "90"}
                onChange={(v) => setDays(Number(v) as 7 | 30 | 90)}
                options={[
                  { value: "7", label: t("dashboard.periodDays", { days: 7 }) },
                  { value: "30", label: t("dashboard.periodDays", { days: 30 }) },
                  { value: "90", label: t("dashboard.periodDays", { days: 90 }) },
                ]}
              />
            </CardAction>
          </CardHeader>
          <CardContent>{charts.data ? <SalesChart data={charts.data.daily} currency={currency} /> : <Skeleton className="h-64 w-full" />}</CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t("dashboard.voucherStatus.title")}</CardTitle>
            <CardDescription>
              {s && s.expiring_soon > 0 ? (
                <span className="inline-flex items-center gap-1">
                  <CalendarClock className="size-3.5" /> {t("dashboard.voucherStatus.expiring", { count: s.expiring_soon })}
                </span>
              ) : (
                t("dashboard.voucherStatus.all")
              )}
            </CardDescription>
          </CardHeader>
          <CardContent>
            {charts.data ? <StatusBreakdown data={charts.data.status_distribution} currency={currency} /> : <Skeleton className="h-48 w-full" />}
          </CardContent>
        </Card>
      </div>

      <div className="grid gap-4 lg:grid-cols-3">
        <MonthlyCard />
        <VoucherActivity />
      </div>
    </div>
  )
}

function DashboardContent() {
  const { user, can } = useAuth()
  return user?.modules.includes("loyalty") && can("loyalty.view") ? <LoyaltyDashboard /> : <VoucherDashboard />
}

export default function DashboardPage() {
  return (
    <RequirePermission permission="dashboard.view">
      <DashboardContent />
    </RequirePermission>
  )
}
