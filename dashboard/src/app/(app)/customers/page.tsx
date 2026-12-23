"use client"

import { useState } from "react"
import Link from "next/link"
import { Plus, UserSquare2 } from "lucide-react"
import { CustomerDialog } from "@/components/common/customer-dialog"
import { EmptyState } from "@/components/common/empty-state"
import { ListLoading } from "@/components/common/list-loading"
import { PageHeader } from "@/components/common/page-header"
import { PaginationBar } from "@/components/common/pagination-bar"
import { QueryError } from "@/components/common/query-error"
import { SearchField } from "@/components/common/search-field"
import { Avatar, hueOf } from "@/components/design/avatar"
import { DotWeek, Roll, Stair } from "@/components/design/charts"
import { guestNames } from "@/components/design/names"
import { Hint, Panel } from "@/components/design/panel"
import { Chip, Tag, type TagTone } from "@/components/design/tag"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Button } from "@/components/ui/button"
import { useDebounce } from "@/hooks/use-debounce"
import { useCustomers } from "@/lib/api/hooks"
import { useCustomerInsights, useLoyaltyInsights } from "@/lib/api/insights"
import type { Customer, CustomerInsights } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { perWeekday, weekdayName } from "@/lib/chart-dates"
import { formatDate, formatNumber, formatRelative } from "@/lib/format"
import { formatMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"

const PROGRAM_TONES: TagTone[] = ["pri", "vio", "grn", "amber"]

/** Who comes most often, on which days, and who stayed away (visits with a loyalty card). */
function GuestCharts({ data, messageProgram }: { data: CustomerInsights; messageProgram?: string }) {
  const t = useT()
  const week = perWeekday(data.days, (d) => d.visits)
  const total = week.reduce((a, b) => a + b, 0)
  const max = Math.max(...week)
  return (
    <div className="gx-grid">
      <Panel
        className="gx-c5 gx-w"
        title={data.top[0] ? t("insights.guests.top", { name: data.top[0].name ?? "–" }) : t("insights.guests.topNone")}
        description={t("insights.guests.topText")}
      >
        {data.top.length ? (
          <Stair
            tone="vio"
            active={0}
            steps={data.top.map((g) => ({
              key: g.id,
              label: (g.name ?? "–").split(" ")[0]!,
              value: g.visits,
              note: t("insights.guests.visits", { count: g.visits }),
              tip: t("insights.guests.visitsTip", { name: g.name ?? "–", count: g.visits }),
            }))}
          />
        ) : null}
      </Panel>
      <Panel
        className="gx-c4 gx-w"
        order={1}
        title={t("insights.guests.when")}
        description={t("insights.last30")}
        aside={max > 0 ? <Chip label={t("insights.strongestDay")}>{weekdayName(week.indexOf(max), "short")}</Chip> : null}
      >
        <div className="my-4">
          <Roll value={formatNumber(total)} />
        </div>
        <DotWeek
          className="mt-auto"
          tone="grn"
          days={week.map((value, day) => ({
            key: day,
            label: weekdayName(day, "short"),
            value,
            tip: t("insights.guests.visitsTip", { name: weekdayName(day, "long"), count: value }),
          }))}
        />
      </Panel>
      <Hint
        className="gx-c3 gx-w"
        look="pink"
        kind={t("insights.hint")}
        number={formatNumber(data.inactive.count)}
        title={t("insights.guests.away", { count: data.inactive.count })}
        text={data.inactive.names.length ? `${guestNames(t, data.inactive)}.` : t("insights.guests.awayNone")}
      >
        {messageProgram && data.inactive.count > 0 ? (
          <Button asChild variant="outline">
            <Link href={`/loyalty/programs/${messageProgram}?tab=messages&audience=inactive`}>{t("insights.writeMessage")}</Link>
          </Button>
        ) : null}
      </Hint>
    </div>
  )
}

function CustomerRow({ customer: c, currency, loyalty }: { customer: Customer; currency: string; loyalty: boolean }) {
  const t = useT()
  const cards = c.loyalty_cards ?? []
  const visits = cards.flatMap((card) => (card.last_visit_at ? [card.last_visit_at] : [])).sort()
  const last = visits.at(-1)
  return (
    <Link href={`/customers/${c.id}`} className="gx-row gx-r-guest focus-visible:ring-ring/50 outline-none focus-visible:rounded-lg focus-visible:ring-3">
      <div className="flex min-w-0 items-center gap-4">
        <Avatar name={c.full_name} seed={c.id} />
        <div className="min-w-0">
          <p className="truncate font-medium">{c.full_name}</p>
          <p className="text-muted-foreground truncate text-xs">{[c.email, c.phone].filter(Boolean).join(", ") || "–"}</p>
        </div>
      </div>
      <div className="gx-below flex min-w-0 flex-wrap gap-2">
        {cards.map((card) => (
          <Tag key={card.id} tone={PROGRAM_TONES[hueOf(card.program) % PROGRAM_TONES.length]}>
            {card.type === "stamps" && card.stamps_required
              ? `${card.program} ${card.balance}/${card.stamps_required}`
              : t("insights.guests.points", { program: card.program, count: formatNumber(card.balance) })}
          </Tag>
        ))}
        {loyalty && !cards.length ? <span className="gx-hide text-muted-foreground">{t("insights.guests.noCards")}</span> : null}
      </div>
      <span className="tabular text-right font-medium min-[761px]:text-left">{formatMoney(c.vouchers_balance ?? 0, currency)}</span>
      <span className="gx-hide tabular">{c.vouchers_count ?? 0}</span>
      <span className="gx-hide text-muted-foreground text-xs">
        {loyalty ? (
          <>
            {last ? formatRelative(last) : t("insights.guests.noVisit")}
            <span className="block">
              {t("customers.col.since")} {formatDate(c.created_at)}
            </span>
          </>
        ) : (
          formatDate(c.created_at)
        )}
      </span>
    </Link>
  )
}

function CustomersContent() {
  const { user, can } = useAuth()
  const [search, setSearch] = useState("")
  const [page, setPage] = useState(1)
  const [creating, setCreating] = useState(false)
  const { data, isLoading, error, refetch } = useCustomers(useDebounce(search), page)
  const currency = user?.restaurant?.currency ?? "EUR"
  const hasLoyalty = !!user?.modules.includes("loyalty")
  const seesCards = hasLoyalty && can("loyalty.view")
  const insights = useCustomerInsights(hasLoyalty)
  const programs = useLoyaltyInsights(undefined, hasLoyalty && can("loyalty.manage"))
  const t = useT()

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("nav.customers")}
        description={data && !search ? t("insights.guests.count", { count: data.meta.total }) : t("customers.description")}
        actions={
          can("customers.manage") ? (
            <Button onClick={() => setCreating(true)}>
              <Plus /> {t("customers.new")}
            </Button>
          ) : null
        }
      />
      {insights.data ? <GuestCharts data={insights.data} messageProgram={programs.data?.programs[0]?.id} /> : null}
      <Panel order={3} className={insights.data ? "!mt-4" : undefined}>
        <SearchField
          className="flex-none"
          value={search}
          onChange={(value) => {
            setSearch(value)
            setPage(1)
          }}
          placeholder={t("customers.searchPlaceholder")}
          label={t("customers.searchLabel")}
        />
        {isLoading ? (
          <ListLoading rows={6} />
        ) : error && !data ? (
          <QueryError error={error} onRetry={() => void refetch()} />
        ) : data?.data.length ? (
          <>
            <div className="gx-row gx-r-guest mt-2" data-head="true" aria-hidden="true">
              <span>{t("ops.col.name")}</span>
              <span>{seesCards ? t("insights.guests.cards") : ""}</span>
              <span>{t("ops.col.balance")}</span>
              <span>{t("customers.col.vouchers")}</span>
              <span>{seesCards ? t("insights.guests.lastVisit") : t("customers.col.since")}</span>
            </div>
            <ul>
              {data.data.map((c) => (
                <li key={c.id}>
                  <CustomerRow customer={c} currency={currency} loyalty={seesCards} />
                </li>
              ))}
            </ul>
            <PaginationBar page={data.meta} onPageChange={setPage} />
          </>
        ) : (
          <EmptyState icon={UserSquare2} title={t("customers.emptyTitle")} description={t("customers.emptyDescription")} />
        )}
      </Panel>
      <CustomerDialog open={creating} onOpenChange={setCreating} />
    </div>
  )
}

export default function CustomersPage() {
  return (
    <RequirePermission permission="customers.view">
      <CustomersContent />
    </RequirePermission>
  )
}
