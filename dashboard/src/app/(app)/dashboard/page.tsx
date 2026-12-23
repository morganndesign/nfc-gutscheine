"use client"

import { useState } from "react"
import { PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { Segmented } from "@/components/common/segmented"
import { GettingStarted } from "@/components/dashboard/getting-started"
import { HintPanel } from "@/components/dashboard/hint-panel"
import { ProgramsPanel, RecentStampsPanel, VisitsPanel } from "@/components/dashboard/loyalty-panels"
import { Purse } from "@/components/dashboard/purse"
import { ActivityPanel, FunnelPanel, MonthPanel, MonthsPanel, RevenuePanel, StatusPanel, WeekPanels } from "@/components/dashboard/voucher-panels"
import { Panel } from "@/components/design/panel"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Skeleton } from "@/components/ui/skeleton"
import { useDashboardStats } from "@/lib/api/hooks"
import { useCustomerInsights, useLoyaltyInsights, useOverviewInsights } from "@/lib/api/insights"
import { useLoyaltyOverview } from "@/lib/api/loyalty"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

type Days = 7 | 30 | 90

const LOADING = ["gx-c4 gx-w", "gx-c8 gx-w", "gx-c4", "gx-c8 gx-w"]

/** The overview (redesign 2026-12-22): voucher money and guests side by side, each only where its module is on. */
function DashboardContent() {
  const { user, can } = useAuth()
  const t = useT()
  const [days, setDays] = useState<Days>(30)
  const hasVouchers = !!user?.modules.includes("vouchers")
  const hasLoyalty = !!user?.modules.includes("loyalty") && can("loyalty.view")

  const stats = useDashboardStats()
  const vouchers = useOverviewInsights(days, hasVouchers)
  const overview = useLoyaltyOverview(days, hasLoyalty)
  const loyalty = useLoyaltyInsights(undefined, hasLoyalty)
  const guests = useCustomerInsights(hasLoyalty && can("customers.view"))

  const v = hasVouchers ? vouchers.data : undefined
  const o = hasLoyalty ? overview.data : undefined
  const broken = (hasVouchers && vouchers.error && !v && vouchers) || (hasLoyalty && overview.error && !o && overview)
  const loading = (hasVouchers && !v && !vouchers.error) || (hasLoyalty && !o && !overview.error)

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("nav.dashboard")}
        actions={
          <>
            <Segmented
              label={t("dashboard.period")}
              value={String(days) as "7" | "30" | "90"}
              onChange={(value) => setDays(Number(value) as Days)}
              options={([7, 30, 90] as const).map((d) => ({ value: String(d) as "7" | "30" | "90", label: t("dashboard.periodDays", { days: d }) }))}
            />
            <span className="text-muted-foreground px-2 text-xs">{t("insights.compared", { days })}</span>
          </>
        }
      />

      {!hasLoyalty && stats.data?.vouchers_sold === 0 ? <GettingStarted /> : null}
      {broken ? (
        <section className="gx-card">
          <QueryError error={broken.error} onRetry={() => void broken.refetch()} />
        </section>
      ) : null}

      <div className="gx-grid">
        {loading ? (
          LOADING.map((className, i) => (
            <Panel key={i} className={className} order={i}>
              <Skeleton className="h-6 w-40" />
              <Skeleton className="mt-6 h-72 w-full" />
            </Panel>
          ))
        ) : (
          <>
            {v ? (
              <>
                <Panel className="gx-c4 gx-w">
                  <Purse data={v} restaurant={user?.restaurant?.name ?? ""} canSell={can("vouchers.sell")} />
                </Panel>
                <FunnelPanel data={v} guests={guests.data} loyalty={loyalty.data} />
                <RevenuePanel data={v} />
                <WeekPanels data={v} wide={!o} />
              </>
            ) : null}
            {!v && o ? <HintPanel loyalty={loyalty.data} /> : null}
            {o ? <VisitsPanel overview={o} wide={!v} /> : null}
            {v ? (
              <>
                <HintPanel vouchers={v} loyalty={loyalty.data} />
                <MonthsPanel />
                <ActivityPanel />
              </>
            ) : null}
            {o ? (
              <>
                <ProgramsPanel overview={o} manage={can("loyalty.manage")} />
                <RecentStampsPanel overview={o} />
              </>
            ) : null}
            {v ? (
              <>
                <MonthPanel days={days} />
                <StatusPanel />
              </>
            ) : null}
          </>
        )}
      </div>
    </div>
  )
}

export default function DashboardPage() {
  return (
    <RequirePermission permission="dashboard.view">
      <DashboardContent />
    </RequirePermission>
  )
}
