"use client"

import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from "recharts"
import { ChartEmpty } from "@/components/charts/chart-empty"
import { ChartContainer, ChartTooltip, type ChartConfig } from "@/components/ui/chart"
import { MoneyTooltip } from "@/components/charts/money-tooltip"
import { formatNumber } from "@/lib/format"
import { regionalLocale } from "@/lib/regional"
import { useT } from "@/lib/i18n"

/** Visits, rewards and new members per day (counts, not money). */
export function LoyaltyChart({ data }: { data: { date: string; visits: number; rewards: number; joined: number }[] }) {
  const t = useT()
  const config = {
    visits: { label: t("overview.chart.visits"), color: "var(--chart-1)" },
    rewards: { label: t("overview.chart.rewards"), color: "var(--chart-2)" },
    joined: { label: t("overview.chart.joined"), color: "var(--chart-3)" },
  } satisfies ChartConfig
  const labels = { visits: t("overview.chart.visits"), rewards: t("overview.chart.rewards"), joined: t("overview.chart.joined") }
  // Buckets are calendar days of the restaurant; format them as plain dates (UTC) so no timezone can shift them.
  const dayFormat = new Intl.DateTimeFormat(regionalLocale(), { day: "2-digit", month: "short", timeZone: "UTC" })
  const fullFormat = new Intl.DateTimeFormat(regionalLocale(), { weekday: "short", day: "2-digit", month: "long", timeZone: "UTC" })
  const toDate = (day: string) => new Date(`${day}T00:00:00Z`)

  if (!data.some((d) => d.visits !== 0 || d.rewards !== 0 || d.joined !== 0)) {
    return <ChartEmpty className="h-64" title={t("overview.chart.emptyTitle")} description={t("overview.chart.emptyDescription")} />
  }

  return (
    <div className="space-y-3">
      <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-xs" aria-hidden>
        {(["visits", "rewards", "joined"] as const).map((key, i) => (
          <span key={key} className="flex items-center gap-1.5">
            <span className="size-2.5 rounded-sm" style={{ background: `var(--chart-${i + 1})` }} /> {labels[key]}
          </span>
        ))}
      </div>
      <ChartContainer config={config} className="aspect-auto h-64 w-full">
        <BarChart data={data} margin={{ left: 4, right: 8, top: 8 }} barGap={1} barCategoryGap="20%" accessibilityLayer>
          <CartesianGrid vertical={false} strokeDasharray="3 3" />
          <XAxis dataKey="date" tickLine={false} axisLine={false} tickMargin={8} minTickGap={24} tickFormatter={(v: string) => dayFormat.format(toDate(v))} />
          <YAxis tickLine={false} axisLine={false} width={32} allowDecimals={false} />
          <ChartTooltip
            cursor={{ fill: "var(--muted)" }}
            content={<MoneyTooltip labels={labels} format={(v) => formatNumber(v)} labelFormatter={(l) => fullFormat.format(toDate(l))} />}
          />
          <Bar dataKey="visits" fill="var(--color-visits)" radius={[3, 3, 0, 0]} maxBarSize={14} />
          <Bar dataKey="rewards" fill="var(--color-rewards)" radius={[3, 3, 0, 0]} maxBarSize={14} />
          <Bar dataKey="joined" fill="var(--color-joined)" radius={[3, 3, 0, 0]} maxBarSize={14} />
        </BarChart>
      </ChartContainer>
    </div>
  )
}
