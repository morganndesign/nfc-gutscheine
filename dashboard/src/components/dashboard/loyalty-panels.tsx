"use client"

import Link from "next/link"
import { ChevronRight, Gift, Plus, Receipt, Star, UserPlus } from "lucide-react"
import { EmptyState } from "@/components/common/empty-state"
import { Figure, Trend } from "@/components/dashboard/voucher-panels"
import { ShareBar, StepChart } from "@/components/design/charts"
import { Panel } from "@/components/design/panel"
import { IconChip, Tag } from "@/components/design/tag"
import { loyaltyAmount } from "@/components/loyalty/units"
import { Button } from "@/components/ui/button"
import type { LoyaltyOverview } from "@/lib/api/types"
import { formatBucket, groupBuckets } from "@/lib/chart-dates"
import { formatNumber, formatRelative } from "@/lib/format"
import { useT } from "@/lib/i18n"
import { cn } from "@/lib/utils"

/** Visits with a loyalty card over the period; rewards and new members are in the tooltip. */
export function VisitsPanel({ overview, wide }: { overview: LoyaltyOverview; wide: boolean }) {
  const t = useT()
  const groups = groupBuckets(overview.daily, wide ? 30 : 15)
  const size = groups.at(-1)?.rows.length ?? 1
  const sum = (rows: LoyaltyOverview["daily"], field: "visits" | "rewards" | "joined") => rows.reduce((total, d) => total + d[field], 0)
  const points = groups.map((g) => {
    const visits = sum(g.rows, "visits")
    return {
      key: g.date,
      value: visits,
      tip: t(size > 1 ? "insights.visits.tipSince" : "insights.visits.tip", {
        day: formatBucket(g.date, { day: "numeric", month: "short" }),
        visits,
        rewards: sum(g.rows, "rewards"),
        joined: sum(g.rows, "joined"),
      }),
    }
  })
  const total = sum(overview.daily, "visits")
  return (
    <Panel
      className={wide ? "gx-c8 gx-w" : "gx-c3"}
      order={2}
      title={t("insights.visits.title", { count: total })}
      description={size > 1 ? t("insights.visits.perDays", { days: size }) : t("insights.visits.perDay")}
    >
      {points.length ? (
        <StepChart
          points={points}
          label={t("insights.visits.title", { count: total })}
          peakLabel={formatNumber(Math.max(...points.map((p) => p.value)))}
          from={formatBucket(overview.daily[0]!.date, { day: "numeric", month: "short" })}
          to={t("insights.today")}
        />
      ) : null}
    </Panel>
  )
}

/** Members, visits, rewards and regulars this month, and each program. */
export function ProgramsPanel({ overview: o, manage }: { overview: LoyaltyOverview; manage: boolean }) {
  const t = useT()
  const most = Math.max(...o.programs.map((p) => p.members), 1)
  return (
    <Panel className="gx-c8 gx-w" order={7} title={t("insights.guests.title")} description={t("insights.guests.text")}>
      <dl className="mt-4 grid grid-cols-2 gap-y-4 xl:grid-cols-4">
        <Figure label={t("overview.members")} value={formatNumber(o.members)} hint={t("overview.membersHint", { count: o.new_members_this_month })} />
        <Figure
          label={t("overview.visits")}
          value={formatNumber(o.visits_this_month)}
          hint={
            <>
              {t("overview.visitsToday", { count: o.visits_today })}, <Trend current={o.visits_this_month} previous={o.visits_previous_month} />
            </>
          }
        />
        <Figure label={t("overview.rewards")} value={formatNumber(o.rewards_this_month)} hint={t("overview.rewardsHint", { count: o.rewards_ready })} />
        <Figure label={t("overview.activeGuests")} value={formatNumber(o.active_guests)} hint={t("overview.activeHint", { count: o.inactive_guests })} />
      </dl>
      {o.programs.length ? (
        <ul className="mt-6">
          {o.programs.map((p) => (
            <li key={p.id} className="border-t">
              <Link href={`/loyalty/programs/${p.id}`} className="hover:bg-field -mx-2 flex items-center gap-4 rounded-lg px-2 py-3">
                <span className="h-8 w-12 shrink-0 rounded-md" style={{ background: p.color }} aria-hidden />
                <span className="min-w-0 flex-1">
                  <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="truncate text-sm font-medium">{p.name}</span>
                    {p.reward_ready > 0 ? <Tag tone="grn">{t("overview.programs.ready", { count: p.reward_ready })}</Tag> : null}
                  </span>
                  <span className="text-muted-foreground block text-xs">
                    {t(p.type === "points" ? "loyalty.type.points" : "loyalty.type.stamps")}, {t("overview.programs.members", { count: p.members })},{" "}
                    {t("overview.programs.line", { visits: p.visits_this_month, rewards: p.rewards_this_month })}
                  </span>
                  <ShareBar share={p.members / most} tone="vio" />
                </span>
                <ChevronRight className="text-muted-foreground size-6 shrink-0" aria-hidden />
              </Link>
            </li>
          ))}
        </ul>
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
    </Panel>
  )
}

/** The latest stamps, rewards and new members. */
export function RecentStampsPanel({ overview, className }: { overview: LoyaltyOverview; className?: string }) {
  const t = useT()
  return (
    <Panel
      className={cn("gx-c4 gx-w", className)}
      order={8}
      title={t("overview.recent.title")}
      aside={
        <Link href="/loyalty" className="text-muted-foreground hover:text-foreground flex items-center gap-1 text-sm font-medium">
          {t("overview.recent.viewAll")} <ChevronRight className="size-6" aria-hidden />
        </Link>
      }
    >
      {overview.recent.length ? (
        <ul className="mt-2">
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
              <li key={e.id} className="border-t">
                <Link href={`/loyalty/cards/${e.card_id}`} className="hover:bg-field -mx-2 flex min-h-15 items-center gap-4 rounded-lg px-2 py-2">
                  <IconChip tone={e.type === "redeem" ? "grn" : e.type === "welcome" ? "pri" : "vio"}>
                    <Icon className="size-5" />
                  </IconChip>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{title}</p>
                    <p className="text-muted-foreground truncate text-xs">
                      {[e.program.name, e.staff, formatRelative(e.created_at)].filter(Boolean).join(", ")}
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
    </Panel>
  )
}
