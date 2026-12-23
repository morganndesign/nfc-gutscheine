"use client"

import { useState, type CSSProperties } from "react"
import Link from "next/link"
import { CalendarClock, ChevronRight, Receipt, Star } from "lucide-react"
import { StatusBreakdown } from "@/components/charts/status-breakdown"
import { EmptyState } from "@/components/common/empty-state"
import { QueryError } from "@/components/common/query-error"
import { Bars, DotWeek, Mirror, Roll, Split, Stair } from "@/components/design/charts"
import { guestNames } from "@/components/design/names"
import { Panel } from "@/components/design/panel"
import { Chip, type TagTone } from "@/components/design/tag"
import { TransactionTypeIcon } from "@/components/vouchers/transaction-type"
import { Button } from "@/components/ui/button"
import { Skeleton } from "@/components/ui/skeleton"
import { useDashboardCharts, useDashboardStats, useRecentActivity } from "@/lib/api/hooks"
import type { CustomerInsights, LoyaltyInsights, OverviewInsights, PaymentMethod } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatBucket, perWeekday, weekdayName } from "@/lib/chart-dates"
import { formatNumber, formatRelative } from "@/lib/format"
import { formatMoney, formatSignedMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"
import { cn } from "@/lib/utils"

const percent = (part: number, whole: number) => (whole > 0 ? Math.round((part / whole) * 100) : 0)

/** What became of the sold vouchers, and three questions the owner asks most. */
export function FunnelPanel({ data, guests, loyalty }: { data: OverviewInsights; guests?: CustomerInsights; loyalty?: LoyaltyInsights }) {
  const t = useT()
  const { sold, used, half, empty } = data.funnel
  const steps = (
    [
      ["insights.funnel.sold", sold],
      ["insights.funnel.used", used],
      ["insights.funnel.half", half],
      ["insights.funnel.empty", empty],
    ] as const
  ).map(([label, value]) => ({
    key: label,
    label: t(label),
    value,
    figure: formatNumber(value),
    note: `${percent(value, sold)} %`,
    tip: t("insights.funnel.tip", { count: value, total: sold, percent: percent(value, sold) }),
  }))
  const top = data.top_vouchers[0]
  const money = (value: number) => formatMoney(value, data.currency)

  const answers: { question: MessageKey; answer: string }[] = [
    {
      question: "insights.ask.balance",
      answer: data.outstanding.vouchers
        ? [
            t("insights.answer.balance", { balance: money(data.outstanding.balance), vouchers: data.outstanding.vouchers }),
            top
              ? t(top.customer ? "insights.answer.highestOf" : "insights.answer.highest", { last4: top.last4, name: top.customer, balance: money(top.balance) })
              : "",
          ].join(" ")
        : t("insights.answer.noBalance"),
    },
  ]
  if (loyalty)
    answers.push({
      question: "insights.ask.rewards",
      answer: loyalty.ready.names.length
        ? t("insights.answer.rewards", { names: guestNames(t, loyalty.ready), count: loyalty.ready.count })
        : t("insights.answer.noRewards"),
    })
  if (guests)
    answers.push({
      question: "insights.ask.regulars",
      answer: guests.top.length
        ? t("insights.answer.regulars", {
            names: guests.top
              .slice(0, 3)
              .map((g) => t("insights.answer.regular", { name: g.name ?? "–", count: g.visits }))
              .join(", "),
          })
        : t("insights.answer.noVisits"),
    })
  const [asked, setAsked] = useState(0)
  const answer = answers[Math.min(asked, answers.length - 1)]!

  return (
    <Panel
      className="gx-c8 gx-w"
      order={1}
      title={t("insights.funnel.title")}
      description={t("insights.funnel.text")}
      aside={
        <Button asChild variant="outline">
          <Link href="/vouchers">{t("insights.funnel.all")}</Link>
        </Button>
      }
    >
      <Stair steps={steps} active={1} className="flex-[1_0_328px]" />
      <div className="gx-ask">
        <h3 className="text-muted-foreground flex items-center gap-2 text-sm font-medium">
          <Star className="size-6" aria-hidden /> {t("insights.ask.title")}
        </h3>
        <p className="gx-answer bg-field my-2 min-h-12 rounded-lg px-4 py-3 text-sm shadow-[0_2px_8px_#1f5eff1a]" aria-live="polite">
          {answer.answer.split(" ").map((word, i) => (
            <span key={`${answer.question}-${i}`} style={{ "--k": i } as CSSProperties}>
              {word}{" "}
            </span>
          ))}
        </p>
        <div className="flex flex-wrap gap-2">
          {answers.map((a, i) => (
            <button
              key={a.question}
              type="button"
              aria-pressed={a === answer}
              onClick={() => setAsked(i)}
              className="hover:bg-field aria-pressed:bg-field focus-visible:ring-ring/50 min-h-12 cursor-pointer rounded-md bg-[color-mix(in_srgb,var(--field)_60%,transparent)] px-4 text-left text-xs font-medium transition-colors outline-none focus-visible:ring-3"
            >
              {t(a.question)}
            </button>
          ))}
        </div>
      </div>
    </Panel>
  )
}

const METHODS: { method: PaymentMethod | "other"; tone: TagTone }[] = [
  { method: "card_terminal", tone: "pri" },
  { method: "online", tone: "grn" },
  { method: "cash", tone: "vio" },
  { method: "bank_transfer", tone: "amber" },
  { method: "other", tone: "dim" },
]

/** Money kept in the period, against the one before, and how the guests paid it. */
export function RevenuePanel({ data }: { data: OverviewInsights }) {
  const t = useT()
  const { total, previous, by_method } = data.revenue
  const change = previous > 0 ? Math.round((total / previous - 1) * 100) : 0
  const money = (value: number) => formatMoney(value, data.currency)
  // The three usual ways are always listed; the others only when something was paid that way.
  const methods = METHODS.filter((m, i) => i < 3 || by_method[m.method])
  return (
    <Panel className="gx-c4 gx-w" order={1} title={t("insights.revenue.title")} description={t("insights.revenue.text")}>
      <div className="my-4">
        <Roll value={money(total)} />
      </div>
      {previous > 0 ? (
        <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-xs">
          <Chip>
            <span className={change >= 0 ? "text-grn" : "text-destructive"} aria-hidden>
              {change >= 0 ? "▲" : "▼"}
            </span>
            <span className="text-foreground">
              <span className="sr-only">{change >= 0 ? "+" : "−"}</span>
              {Math.abs(change)} %
            </span>
          </Chip>
          {t("insights.before", { value: money(previous) })}
        </p>
      ) : (
        <p className="text-muted-foreground text-xs">{t("insights.revenue.noPrevious")}</p>
      )}
      <div className="h-4" />
      <Split
        parts={methods.map(({ method, tone }) => ({
          key: method,
          label: t(method === "other" ? "insights.method.other" : (`payment.method.${method}` as MessageKey)),
          value: Math.max(0, by_method[method] ?? 0),
          figure: money(by_method[method] ?? 0),
          tone,
        }))}
      />
    </Panel>
  )
}

/** A count over the period, its strongest weekday and the difference to the period before. */
function WeekPanel({ data, field, tone }: { data: OverviewInsights; field: "sales" | "redemptions"; tone: TagTone }) {
  const t = useT()
  const week = perWeekday(data.days, (d) => d[field])
  const total = week.reduce((a, b) => a + b, 0)
  const before = data.previous[field]
  const max = Math.max(...week)
  const difference = total - before
  return (
    <Panel
      order={3}
      title={t(`insights.${field}.title`)}
      description={t(`insights.${field}.text`)}
      aside={max > 0 ? <Chip label={t("insights.strongestDay")}>{weekdayName(week.indexOf(max), "short")}</Chip> : null}
    >
      <div className="gx-dotrow mt-auto pt-4">
        <Roll value={formatNumber(total)} />
        <DotWeek
          tone={tone}
          rows={5}
          days={week.map((value, day) => ({
            key: day,
            label: weekdayName(day, "short"),
            value,
            tip: t(`insights.${field}.tip`, { day: weekdayName(day, "long"), count: value }),
          }))}
        />
        <p className="text-right">
          <span className="text-muted-foreground block text-xs">{t("insights.before", { value: formatNumber(before) })}</span>
          <span className="tabular text-sm font-medium">
            {difference > 0 ? "+" : difference < 0 ? "−" : "±"}
            {formatNumber(Math.abs(difference))}
          </span>
        </p>
      </div>
    </Panel>
  )
}

export function WeekPanels({ data, wide }: { data: OverviewInsights; wide: boolean }) {
  return (
    <div className={cn("gx-w grid gap-4", wide ? "gx-c8" : "gx-c5")}>
      <WeekPanel data={data} field="sales" tone="grn" />
      <WeekPanel data={data} field="redemptions" tone="pri" />
    </div>
  )
}

/** Money kept per month over the last year. */
export function MonthsPanel() {
  const { user } = useAuth()
  const t = useT()
  const charts = useDashboardCharts(30)
  const currency = user?.restaurant?.currency ?? "EUR"
  const months = charts.data?.monthly
  const total = months?.reduce((sum, m) => sum + m.revenue, 0) ?? 0
  return (
    <Panel
      className="gx-c4"
      order={5}
      title={t("insights.months.title")}
      description={months ? t("insights.months.text", { amount: formatMoney(total, currency) }) : null}
    >
      {months ? (
        <Bars
          label={t("dashboard.monthly.description")}
          active={months.length - 1}
          bars={months.map((m) => ({
            key: m.month,
            label: formatBucket(m.month, { month: "narrow" }),
            value: Math.max(0, m.revenue),
            tip: `${formatBucket(m.month, { month: "long", year: "numeric" })}: ${formatMoney(m.revenue, currency)}`,
          }))}
        />
      ) : charts.error ? (
        <QueryError error={charts.error} onRetry={() => void charts.refetch()} />
      ) : (
        <Skeleton className="mt-4 h-56 w-full" />
      )}
    </Panel>
  )
}

/** The latest voucher bookings. */
export function ActivityPanel({ limit = 4 }: { limit?: number }) {
  const { can } = useAuth()
  const activity = useRecentActivity(8)
  const t = useT()
  return (
    <Panel
      className="gx-c4"
      order={6}
      title={t("dashboard.activity.title")}
      aside={
        can("transactions.view") ? (
          <Link href="/transactions" className="text-muted-foreground hover:text-foreground flex items-center gap-1 text-sm font-medium">
            {t("dashboard.activity.viewAll")} <ChevronRight className="size-6" aria-hidden />
          </Link>
        ) : null
      }
    >
      {activity.isLoading ? (
        <div className="mt-4 space-y-3">
          {Array.from({ length: limit }).map((_, i) => (
            <Skeleton key={i} className="h-10 w-full" />
          ))}
        </div>
      ) : activity.error && !activity.data ? (
        <QueryError error={activity.error} onRetry={() => void activity.refetch()} />
      ) : activity.data?.length ? (
        <ul className="mt-2">
          {activity.data.slice(0, limit).map((tx) => {
            const row = (
              <>
                <TransactionTypeIcon type={tx.type} />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium">{t(`ops.txType.${tx.type}` as MessageKey)}</p>
                  <p className="text-muted-foreground truncate text-xs">
                    {tx.voucher ? `•• ${tx.voucher.voucher_number.slice(-4)}, ` : ""}
                    {tx.user?.name ?? tx.device?.name ?? t("ops.system")}, {formatRelative(tx.created_at)}
                  </p>
                </div>
                <span className={cn("tabular text-sm font-medium", tx.amount > 0 && "text-grn", tx.reversed && "line-through opacity-60")}>
                  {formatSignedMoney(tx.amount, tx.currency)}
                </span>
              </>
            )
            return (
              <li key={tx.id} className="border-t">
                {tx.voucher ? (
                  <Link href={`/vouchers/${tx.voucher.id}`} className="hover:bg-field -mx-2 flex min-h-15 items-center gap-4 rounded-lg px-2 py-2">
                    {row}
                  </Link>
                ) : (
                  <div className="flex min-h-15 items-center gap-4 py-2">{row}</div>
                )}
              </li>
            )
          })}
        </ul>
      ) : (
        <EmptyState icon={Receipt} title={t("dashboard.activity.emptyTitle")} description={t("dashboard.activity.emptyDescription")} />
      )}
    </Panel>
  )
}

export function Figure({ label, value, hint }: { label: string; value: string; hint?: React.ReactNode }) {
  return (
    <div className="min-w-0 border-l pl-4">
      <dt className="text-muted-foreground text-xs">{label}</dt>
      <dd>
        <span className="tabular block text-2xl leading-8 font-semibold tracking-[-0.025em]">{value}</span>
        {hint ? <span className="text-muted-foreground block text-xs">{hint}</span> : null}
      </dd>
    </div>
  )
}

export function Trend({ current, previous }: { current: number; previous: number }) {
  const t = useT()
  if (previous <= 0) return <span>{t("dashboard.trend.noPrevious")}</span>
  const change = ((current - previous) / previous) * 100
  const up = change >= 0
  return (
    <span>
      <span className={up ? "text-grn" : "text-destructive"}>
        {up ? "▲" : "▼"} {Math.abs(change).toFixed(0)}%
      </span>{" "}
      {t("dashboard.trend.vsLastMonth")}
    </span>
  )
}

/** This month's voucher money next to last month's, with the days as bars. */
export function MonthPanel({ days }: { days: 7 | 30 | 90 }) {
  const { user } = useAuth()
  const t = useT()
  const stats = useDashboardStats()
  const charts = useDashboardCharts(days)
  const currency = user?.restaurant?.currency ?? "EUR"
  const s = stats.data
  const daily = charts.data?.daily
  const money = (value: number) => formatMoney(value, currency)
  return (
    <Panel className="gx-c8 gx-w" order={7} title={t("insights.month.title")} description={t("insights.month.text")}>
      {/* No figures rather than wrong ones: "0 € outstanding" while the server is unreachable would be false. */}
      {s ? (
        <dl className="mt-4 grid grid-cols-2 gap-y-4 xl:grid-cols-4">
          <Figure
            label={t("dashboard.revenueMonth")}
            value={money(s.monthly_revenue)}
            hint={<Trend current={s.monthly_revenue} previous={s.previous_month_revenue} />}
          />
          <Figure
            label={t("dashboard.redeemedMonth")}
            value={money(s.monthly_redeemed)}
            hint={t("dashboard.redeemedToday", { amount: money(s.today_redeemed) })}
          />
          <Figure
            label={t("dashboard.vouchersSold")}
            value={formatNumber(s.vouchers_sold)}
            hint={t("dashboard.vouchersSoldHint", { month: s.vouchers_sold_this_month, empty: s.vouchers_empty })}
          />
          <Figure
            label={t("dashboard.outstanding")}
            value={money(s.outstanding_balance)}
            hint={t("dashboard.outstandingHint", { count: s.outstanding_vouchers })}
          />
        </dl>
      ) : stats.error ? (
        <QueryError error={stats.error} onRetry={() => void stats.refetch()} />
      ) : (
        <Skeleton className="mt-4 h-20 w-full" />
      )}
      {daily?.length ? (
        <Mirror
          label={t("insights.month.chart")}
          from={formatBucket(daily[0]!.date, { day: "numeric", month: "short" })}
          to={t("insights.today")}
          bars={daily.map((d) => ({
            key: d.date,
            up: Math.max(0, d.sold),
            down: Math.max(0, d.redeemed),
            tip: t("insights.month.tip", {
              day: formatBucket(d.date, { weekday: "short", day: "numeric", month: "long" }),
              sold: money(d.sold),
              redeemed: money(d.redeemed),
            }),
          }))}
        />
      ) : null}
    </Panel>
  )
}

/** Vouchers by status, and how many run out soon. */
export function StatusPanel() {
  const { user } = useAuth()
  const t = useT()
  const stats = useDashboardStats()
  const charts = useDashboardCharts(30)
  const soon = stats.data?.expiring_soon ?? 0
  return (
    <Panel
      className="gx-c4 gx-w"
      order={8}
      title={t("dashboard.voucherStatus.title")}
      description={
        soon > 0 ? (
          <span className="inline-flex items-center gap-1">
            <CalendarClock className="size-5" aria-hidden /> {t("dashboard.voucherStatus.expiring", { count: soon })}
          </span>
        ) : (
          t("dashboard.voucherStatus.all")
        )
      }
    >
      <div className="mt-4">
        {charts.data ? (
          <StatusBreakdown data={charts.data.status_distribution} currency={user?.restaurant?.currency ?? "EUR"} />
        ) : (
          <Skeleton className="h-48 w-full" />
        )}
      </div>
    </Panel>
  )
}
