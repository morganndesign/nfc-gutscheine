"use client"

import { useState } from "react"
import Link from "next/link"
import { ChevronRight, Download, Filter, Loader2, Plus, Ticket } from "lucide-react"
import { toast } from "sonner"
import { EmptyState } from "@/components/common/empty-state"
import { ListLoading } from "@/components/common/list-loading"
import { PageHeader } from "@/components/common/page-header"
import { PaginationBar } from "@/components/common/pagination-bar"
import { QueryError } from "@/components/common/query-error"
import { SearchField } from "@/components/common/search-field"
import { Segmented } from "@/components/common/segmented"
import { LoyaltyBadge, OnlineBadge, StatusBadge, VOUCHER_STATUSES, displayStatus, statusLabelKey } from "@/components/common/status-badge"
import { Roll, ShareBar, Split, Stair } from "@/components/design/charts"
import { MiniCard } from "@/components/design/mini-card"
import { Hint, Panel } from "@/components/design/panel"
import { RequirePermission } from "@/components/layout/auth-guard"
import { useMediumLabel, voucherMedium } from "@/components/vouchers/voucher-medium"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { useDebounce } from "@/hooks/use-debounce"
import { downloadFile, errorMessage } from "@/lib/api/client"
import { useVouchers, type VoucherFilters } from "@/lib/api/hooks"
import { useVoucherInsights } from "@/lib/api/insights"
import type { Voucher, VoucherInsights, VoucherMedium, VoucherStatus } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatDate, formatNumber } from "@/lib/format"
import { formatMoney, formatMoneyShort } from "@/lib/money"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"
import type { TagTone } from "@/components/design/tag"

const SORTS: { value: string; label: MessageKey }[] = [
  { value: "-created_at", label: "vouchers.list.sortNewest" },
  { value: "created_at", label: "vouchers.list.sortOldest" },
  { value: "-balance", label: "vouchers.list.sortHighestBalance" },
  { value: "balance", label: "vouchers.list.sortLowestBalance" },
  { value: "expires_at", label: "vouchers.list.sortExpiring" },
  { value: "-last_used_at", label: "vouchers.list.sortRecentlyUsed" },
]

/** The choices next to the search; "custom" is a combination ticked in the filter menu. */
type Quick = "all" | "active" | "empty" | "unused" | "blocked" | "custom"

const QUICK: Record<Exclude<Quick, "custom">, Pick<VoucherFilters, "status" | "min_balance" | "max_balance" | "unused">> = {
  all: {},
  active: { status: ["active"], min_balance: 1 },
  empty: { status: ["active"], max_balance: 0 },
  unused: { unused: 1 },
  blocked: { status: ["blocked"] },
}

const MEDIUM_TONE: Record<VoucherMedium, TagTone> = { printable_qr: "pri", nfc_card: "vio", wallet: "grn" }

function VoucherCharts({ data, onShowUnused }: { data: VoucherInsights; onShowUnused: () => void }) {
  const t = useT()
  const mediumLabel = useMediumLabel()
  const money = (value: number) => formatMoney(value, data.currency)
  const steps = data.buckets.map((b) => ({
    key: String(b.from),
    label: b.to === null ? t("insights.vouchers.more") : t("insights.vouchers.upTo", { amount: formatMoneyShort(b.to, data.currency) }),
    value: b.vouchers,
    figure: formatNumber(b.vouchers),
    note: formatMoneyShort(Math.round(b.balance / 100) * 100, data.currency),
    tip: t("insights.vouchers.leftTip", { count: b.vouchers, balance: money(b.balance) }),
  }))
  const most = data.buckets.reduce((best, b, i) => (b.balance > data.buckets[best]!.balance ? i : best), 0)
  return (
    <div className="gx-grid">
      <Panel
        className="gx-c4 gx-w"
        order={1}
        title={t("insights.vouchers.open.title")}
        description={t("insights.vouchers.open.text", { count: data.outstanding.vouchers })}
      >
        <div className="my-4">
          <Roll value={money(data.outstanding.balance)} />
        </div>
        {data.outstanding.media.length ? (
          <Split
            parts={data.outstanding.media.map((m) => ({
              key: m.medium,
              label: mediumLabel(m.medium),
              value: m.balance,
              figure: money(m.balance),
              tone: MEDIUM_TONE[m.medium],
            }))}
          />
        ) : null}
      </Panel>
      <Panel className="gx-c5 gx-w" title={t("insights.vouchers.left.title")} description={t("insights.vouchers.left.text")}>
        <Stair steps={steps} active={most} />
      </Panel>
      <Hint
        className="gx-c3 gx-w"
        kind={t("insights.hint")}
        number={formatNumber(data.unused.vouchers)}
        title={t("insights.vouchers.never.title", { count: data.unused.vouchers })}
        text={t("insights.vouchers.never.text", { balance: money(data.unused.balance) })}
      >
        {data.unused.vouchers > 0 ? (
          <Button variant="outline" onClick={onShowUnused}>
            {t("insights.show")}
          </Button>
        ) : null}
      </Hint>
    </div>
  )
}

function VoucherRow({ voucher }: { voucher: Voucher }) {
  const t = useT()
  const mediumLabel = useMediumLabel()
  const status = displayStatus(voucher)
  const medium = voucherMedium(voucher)
  const customer = voucher.customer?.full_name
  return (
    <Link
      href={`/vouchers/${voucher.id}`}
      className="gx-row gx-r-voucher focus-visible:ring-ring/50 outline-none focus-visible:rounded-lg focus-visible:ring-3"
    >
      <div className="flex min-w-0 items-center gap-4">
        <MiniCard plastic={medium === "nfc_card"} muted={status !== "active"} />
        <div className="min-w-0">
          <p className="tabular font-medium" title={voucher.voucher_number_formatted}>
            •••• {voucher.voucher_number.slice(-4)}
          </p>
          <p className="text-muted-foreground truncate text-xs">{mediumLabel(medium)}</p>
        </div>
      </div>
      <div className="gx-hide min-w-0">
        <p className="truncate">{customer ?? t("insights.purse.noCustomer")}</p>
        {voucher.recipient_name ? (
          <p className="text-muted-foreground truncate text-xs">{t("insights.vouchers.for", { name: voucher.recipient_name })}</p>
        ) : null}
      </div>
      <div className="gx-below min-w-0">
        <p className="tabular flex items-baseline justify-between gap-4">
          <span className="font-medium">{formatMoney(voucher.balance, voucher.currency)}</span>
          <span className="text-muted-foreground text-xs">{t("insights.vouchers.of", { amount: formatMoney(voucher.total_loaded, voucher.currency) })}</span>
        </p>
        <ShareBar share={voucher.total_loaded > 0 ? voucher.balance / voucher.total_loaded : 0} hatched />
      </div>
      <div className="flex min-w-0 flex-wrap items-center gap-1 max-[760px]:justify-end">
        {status !== "active" ? <StatusBadge status={status} /> : null}
        {voucher.loyalty ? <LoyaltyBadge /> : null}
        {voucher.online ? <OnlineBadge /> : null}
        <span className="text-muted-foreground w-full text-xs max-[760px]:text-right">
          {formatDate(voucher.created_at)}
          {voucher.expires_at ? (
            <span className={voucher.is_expired ? "text-amber" : undefined}> {t("insights.vouchers.until", { date: formatDate(voucher.expires_at) })}</span>
          ) : null}
        </span>
      </div>
      <ChevronRight className="gx-hide text-muted-foreground size-6" aria-hidden />
    </Link>
  )
}

function VouchersContent() {
  const { can } = useAuth()
  const t = useT()
  const [search, setSearch] = useState("")
  const [quick, setQuick] = useState<Quick>(() =>
    typeof window !== "undefined" && new URLSearchParams(window.location.search).get("unused") === "1" ? "unused" : "all",
  )
  const [status, setStatus] = useState<VoucherStatus[]>([])
  const [loyalty, setLoyalty] = useState(false)
  const [sort, setSort] = useState("-created_at")
  const [page, setPage] = useState(1)
  const [exporting, setExporting] = useState(false)
  const debounced = useDebounce(search)

  // The list and its CSV export always use the same selection.
  const selection: VoucherFilters = {
    search: debounced,
    sort,
    ...(quick === "custom" ? { status } : QUICK[quick]),
    ...(loyalty ? { loyalty: 1 as const } : {}),
  }
  const { data, isLoading, isFetching, error, refetch } = useVouchers({ ...selection, page, per_page: 25 })
  const insights = useVoucherInsights()
  const counts = insights.data?.counts
  const filtered = !!debounced || quick !== "all" || loyalty
  const ticked = (quick === "custom" ? status.length : 0) + (loyalty ? 1 : 0)

  const choose = (value: Quick) => {
    setQuick(value)
    setStatus([])
    setPage(1)
  }
  const toggleStatus = (s: VoucherStatus) => {
    const next = status.includes(s) ? status.filter((x) => x !== s) : [...status, s]
    setStatus(next)
    setQuick(next.length ? "custom" : "all")
    setPage(1)
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("vouchers.title")}
        description={
          insights.data
            ? t("insights.vouchers.summary", {
                count: insights.data.outstanding.vouchers,
                balance: formatMoney(insights.data.outstanding.balance, insights.data.currency),
              })
            : t("vouchers.list.description")
        }
        actions={
          <>
            {can("vouchers.export") ? (
              <Button
                variant="outline"
                disabled={exporting}
                onClick={async () => {
                  setExporting(true)
                  try {
                    await downloadFile("/vouchers/export", { ...selection }, "vouchers.csv")
                  } catch (e) {
                    toast.error(errorMessage(e))
                  } finally {
                    setExporting(false)
                  }
                }}
              >
                {exporting ? <Loader2 className="animate-spin" /> : <Download />} {t("vouchers.list.export")}
              </Button>
            ) : null}
            {can("vouchers.sell") ? (
              <Button asChild>
                <Link href="/vouchers/new">
                  <Plus /> {t("vouchers.sell")}
                </Link>
              </Button>
            ) : null}
          </>
        }
      />

      {insights.data ? <VoucherCharts data={insights.data} onShowUnused={() => choose("unused")} /> : null}

      <Panel order={3} className="!mt-4">
        <div className="flex flex-wrap gap-2">
          <SearchField
            value={search}
            onChange={(value) => {
              setSearch(value)
              setPage(1)
            }}
            placeholder={t("vouchers.list.searchPlaceholder")}
            label={t("vouchers.list.searchAria")}
          />
          <Segmented<Quick>
            label={t("vouchers.col.status")}
            value={quick}
            onChange={choose}
            options={[
              { value: "all", label: t("insights.vouchers.all") },
              { value: "active", label: t("insights.vouchers.active", { count: counts?.active ?? "" }) },
              { value: "empty", label: t("insights.vouchers.empty", { count: counts?.empty ?? "" }) },
              { value: "unused", label: t("insights.vouchers.unused", { count: insights.data?.unused.vouchers ?? "" }) },
              { value: "blocked", label: t("insights.vouchers.blocked", { count: counts ? (counts.blocked ?? 0) : "" }) },
            ]}
          />
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="outline" size="icon" className="relative" aria-label={t("insights.vouchers.filter")} title={t("insights.vouchers.filter")}>
                <Filter />
                {ticked ? (
                  <span className="bg-pri tabular absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-xs text-white dark:text-[#0e0f11]">
                    {ticked}
                  </span>
                ) : null}
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-64">
              <DropdownMenuLabel>{t("vouchers.list.filterByStatus")}</DropdownMenuLabel>
              {VOUCHER_STATUSES.map((s) => (
                <DropdownMenuCheckboxItem key={s} checked={status.includes(s)} onCheckedChange={() => toggleStatus(s)} onSelect={(e) => e.preventDefault()}>
                  {t(statusLabelKey(s))}
                </DropdownMenuCheckboxItem>
              ))}
              <DropdownMenuSeparator />
              <DropdownMenuCheckboxItem
                checked={loyalty}
                onCheckedChange={(v) => {
                  setLoyalty(v === true)
                  setPage(1)
                }}
                onSelect={(e) => e.preventDefault()}
              >
                {t("vouchers.loyalty.only")}
              </DropdownMenuCheckboxItem>
            </DropdownMenuContent>
          </DropdownMenu>
          <Select value={sort} onValueChange={(v) => (setSort(v), setPage(1))}>
            <SelectTrigger className="w-56" aria-label={t("vouchers.list.sortAria")}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {SORTS.map((s) => (
                <SelectItem key={s.value} value={s.value}>
                  {t(s.label)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>

        {isLoading ? (
          <ListLoading />
        ) : error && !data ? (
          <QueryError error={error} onRetry={() => void refetch()} />
        ) : data && data.data.length > 0 ? (
          <div className={isFetching ? "opacity-70 transition-opacity" : ""}>
            <div className="gx-row gx-r-voucher mt-2" data-head="true" aria-hidden="true">
              <span>{t("vouchers.col.voucher")}</span>
              <span>{t("vouchers.col.customer")}</span>
              <span>{t("vouchers.col.balance")}</span>
              <span>{t("insights.vouchers.sold")}</span>
            </div>
            <ul>
              {data.data.map((voucher) => (
                <li key={voucher.id}>
                  <VoucherRow voucher={voucher} />
                </li>
              ))}
            </ul>
            <PaginationBar page={data.meta} onPageChange={setPage} />
          </div>
        ) : (
          <EmptyState
            icon={Ticket}
            title={filtered ? t("vouchers.list.noMatches") : t("vouchers.list.empty")}
            description={filtered ? t("vouchers.list.noMatchesHint") : t("vouchers.list.emptyHint")}
            action={
              filtered ? (
                <Button
                  variant="outline"
                  onClick={() => {
                    setSearch("")
                    setLoyalty(false)
                    choose("all")
                  }}
                >
                  {t("vouchers.list.clearFilters")}
                </Button>
              ) : can("vouchers.sell") ? (
                <Button asChild>
                  <Link href="/vouchers/new">
                    <Plus /> {t("vouchers.sell")}
                  </Link>
                </Button>
              ) : undefined
            }
          />
        )}
      </Panel>
    </div>
  )
}

export default function VouchersPage() {
  return (
    <RequirePermission permission="vouchers.view">
      <VouchersContent />
    </RequirePermission>
  )
}
