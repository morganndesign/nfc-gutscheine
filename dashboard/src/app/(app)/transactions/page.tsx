"use client"

import { useState } from "react"
import Link from "next/link"
import { ArrowLeftRight, Download, Filter, Loader2, RotateCcw } from "lucide-react"
import { toast } from "sonner"
import { EmptyState } from "@/components/common/empty-state"
import { ListLoading } from "@/components/common/list-loading"
import { PageHeader } from "@/components/common/page-header"
import { PaginationBar } from "@/components/common/pagination-bar"
import { QueryError } from "@/components/common/query-error"
import { ReasonDialog } from "@/components/common/reason-dialog"
import { SearchField } from "@/components/common/search-field"
import { Segmented } from "@/components/common/segmented"
import { LoyaltyBadge } from "@/components/common/status-badge"
import { Mirror, Roll, Split } from "@/components/design/charts"
import { Panel } from "@/components/design/panel"
import { Tag } from "@/components/design/tag"
import { RequirePermission } from "@/components/layout/auth-guard"
import { TRANSACTION_TYPES, TransactionTypeIcon } from "@/components/vouchers/transaction-type"
import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Input } from "@/components/ui/input"
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover"
import { useDebounce } from "@/hooks/use-debounce"
import { downloadFile, errorMessage } from "@/lib/api/client"
import { useReverseTransaction, useTransactions } from "@/lib/api/hooks"
import { useTransactionSummary } from "@/lib/api/insights"
import type { Transaction, TransactionSummary, TransactionType } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatBucket, groupBuckets } from "@/lib/chart-dates"
import { byDay, dayTitle } from "@/lib/day-title"
import { formatTime, todayInput } from "@/lib/format"
import { formatMoney, formatSignedMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"
import { cn } from "@/lib/utils"

type Period = "7" | "30" | "all" | "custom"
type TypeChoice = "all" | Exclude<TransactionType, "refund"> | "custom"

/** Days as bars, money in upwards and redemptions downwards, for exactly the entries in the list below. */
function LedgerCharts({ data }: { data: TransactionSummary }) {
  const t = useT()
  const money = (value: number) => formatMoney(value, data.currency)
  const month = data.unit === "month"
  const groups = groupBuckets(data.series, month ? 24 : 15)
  const joined = groups.some((g) => g.rows.length > 1)
  const total = (rows: TransactionSummary["series"], field: "in" | "out") => rows.reduce((sum, r) => sum + r[field], 0)
  const taken = data.sold + data.reloaded
  const difference = taken - data.redeemed - data.refunded
  const label = (date: string) => formatBucket(date, month ? { month: "long", year: "numeric" } : { day: "numeric", month: "short" })
  const last = data.series.at(-1)?.date ?? ""
  const current = month ? todayInput().slice(0, 7) : todayInput()
  return (
    <div className="gx-grid">
      <Panel
        className="gx-c8 gx-w"
        title={t("insights.bookings.count", { count: data.count })}
        description={t("insights.bookings.chart")}
        aside={
          <p className="text-muted-foreground flex flex-wrap gap-4 text-xs" aria-hidden>
            <span className="flex items-center gap-2">
              <span className="bg-pri size-2 rounded-full" /> {t("insights.bookings.in")}
            </span>
            <span className="flex items-center gap-2">
              <span className="bg-vio size-2 rounded-full" /> {t("insights.bookings.out")}
            </span>
          </p>
        }
      >
        <Mirror
          label={t("insights.bookings.chart")}
          from={groups[0] ? label(groups[0].date) : ""}
          to={last === current && !month ? t("insights.today") : last ? label(last) : ""}
          bars={groups.map((g) => ({
            key: g.date,
            up: Math.max(0, total(g.rows, "in")),
            down: Math.max(0, total(g.rows, "out")),
            tip: t(joined ? "insights.bookings.tipSince" : "insights.bookings.tip", {
              day: label(g.date),
              in: money(total(g.rows, "in")),
              out: money(total(g.rows, "out")),
            }),
          }))}
        />
      </Panel>
      <Panel
        className="gx-c4 gx-w"
        order={1}
        title={t(difference >= 0 ? "insights.bookings.moreSold" : "insights.bookings.moreRedeemed")}
        description={t("insights.bookings.difference")}
      >
        <div className="my-4">
          <Roll value={formatSignedMoney(difference, data.currency)} />
        </div>
        <Split
          parts={[
            { key: "sold", label: t("insights.bookings.sales"), value: data.sold, figure: money(data.sold), tone: "pri" },
            { key: "reloaded", label: t("insights.bookings.reloads"), value: data.reloaded, figure: money(data.reloaded), tone: "grn" },
            { key: "redeemed", label: t("insights.bookings.redemptions"), value: data.redeemed, figure: money(data.redeemed), tone: "vio" },
            ...(data.refunded > 0
              ? [{ key: "refunded", label: t("insights.bookings.refunds"), value: data.refunded, figure: money(data.refunded), tone: "amber" as const }]
              : []),
            ...(data.gifted > 0
              ? [{ key: "gifted", label: t("insights.bookings.gifted"), value: data.gifted, figure: money(data.gifted), tone: "dim" as const }]
              : []),
          ]}
        />
      </Panel>
    </div>
  )
}

function LedgerRow({ tx, onReverse }: { tx: Transaction; onReverse?: () => void }) {
  const t = useT()
  const actor = actorName(tx)
  const method = tx.payment && tx.payment.method !== "complimentary" ? t(`payment.method.${tx.payment.method}` as MessageKey) : null
  const reference = tx.reference ?? tx.note
  return (
    <li className={cn("gx-row gx-r-booking", tx.reversed && "opacity-60")}>
      <TransactionTypeIcon type={tx.type} />
      <div className="min-w-0">
        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium">
          {t(`ops.txType.${tx.type}` as MessageKey)}
          {tx.reversed ? <Tag>{t("transactions.reversed")}</Tag> : null}
          {/* Loyalty value is never money: marked so it is not read as a paid top-up (audit L6). */}
          {tx.payment?.method === "complimentary" ? <LoyaltyBadge /> : null}
        </p>
        <p className="text-muted-foreground tabular truncate text-xs">
          {tx.voucher ? (
            <>
              <Link href={`/vouchers/${tx.voucher.id}`} className="hover:text-foreground underline underline-offset-3">
                •• {tx.voucher.voucher_number.slice(-4)}
              </Link>
              ,{" "}
            </>
          ) : null}
          {formatTime(tx.created_at)}
          <span className="min-[761px]:hidden">, {actor ?? t("ops.system")}</span>
        </p>
      </div>
      <div className="gx-hide min-w-0">
        <p className="truncate">{actor ?? t("ops.system")}</p>
        {tx.device && actor !== tx.device.name ? <p className="text-muted-foreground truncate text-xs">{tx.device.name}</p> : null}
      </div>
      <div className="gx-hide text-muted-foreground min-w-0">
        {method ? <p className="truncate">{method}</p> : null}
        {reference ? (
          <p className={cn("truncate", method && "text-xs")} title={reference}>
            {reference}
          </p>
        ) : null}
      </div>
      <p className="tabular text-right">
        <span className={cn("block font-medium", tx.amount > 0 && "text-grn", tx.reversed && "line-through")}>{formatSignedMoney(tx.amount, tx.currency)}</span>
        <span className="text-muted-foreground block text-xs">{t("insights.bookings.left", { amount: formatMoney(tx.balance_after, tx.currency) })}</span>
      </p>
      {onReverse ? (
        <Button variant="outline" size="icon" aria-label={t("transactions.reverseTitle")} title={t("transactions.reverse")} onClick={onReverse}>
          <RotateCcw />
        </Button>
      ) : (
        <span />
      )}
    </li>
  )
}

function TransactionsContent() {
  const { can } = useAuth()
  const [search, setSearch] = useState("")
  const [types, setTypes] = useState<TransactionType[]>([])
  const [period, setPeriod] = useState<Period>("30")
  const [range, setRange] = useState({ from: "", to: "" })
  const [page, setPage] = useState(1)
  const [exporting, setExporting] = useState(false)
  const [reversing, setReversing] = useState<string | null>(null)
  const debounced = useDebounce(search)
  const reverse = useReverseTransaction()
  const t = useT()

  const { from, to } = period === "custom" ? range : { from: period === "all" ? "" : todayInput(1 - Number(period)), to: "" }
  // The chart, the list and the CSV export always cover the same entries.
  const selection = { search: debounced, type: types, from, to }
  const { data, isLoading, isFetching, error, refetch } = useTransactions({ ...selection, page, per_page: 50 })
  const summary = useTransactionSummary(selection)

  const typeChoice: TypeChoice = types.length === 0 ? "all" : types.length === 1 && types[0] !== "refund" ? (types[0] as TypeChoice) : "custom"
  const ticked = (typeChoice === "custom" ? types.length : 0) + (period === "custom" ? 1 : 0)
  const setDay = (field: "from" | "to", value: string) => {
    const next = { from, to, [field]: value }
    setRange(next)
    setPeriod(next.from || next.to ? "custom" : "all")
    setPage(1)
  }

  // Entries under their day. A day cut by the page has no total, because it would be a wrong one.
  const days = byDay<Transaction>(data?.data ?? [])
  const complete = (i: number) => (i > 0 || data?.meta.current_page === 1) && (i < days.length - 1 || data?.meta.current_page === data?.meta.last_page)

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("nav.transactions")}
        description={t("transactions.description")}
        actions={
          can("transactions.export") ? (
            <Button
              variant="outline"
              disabled={exporting}
              onClick={async () => {
                setExporting(true)
                try {
                  await downloadFile("/transactions/export", selection, "transactions.csv")
                } catch (e) {
                  toast.error(errorMessage(e))
                } finally {
                  setExporting(false)
                }
              }}
            >
              {exporting ? <Loader2 className="animate-spin" /> : <Download />} {t("transactions.export")}
            </Button>
          ) : null
        }
      />

      {summary.data ? <LedgerCharts data={summary.data} /> : null}

      <Panel order={3} className="!mt-4">
        <div className="flex flex-wrap gap-2">
          <SearchField
            value={search}
            onChange={(value) => {
              setSearch(value)
              setPage(1)
            }}
            placeholder={t("transactions.searchPlaceholder")}
            label={t("transactions.searchLabel")}
          />
          <Segmented<TypeChoice>
            label={t("ops.col.type")}
            value={typeChoice}
            onChange={(value) => {
              setTypes(value === "all" || value === "custom" ? [] : [value])
              setPage(1)
            }}
            options={[
              { value: "all", label: t("insights.typeAll") },
              ...(["issue", "reload", "redemption", "reversal"] as const).map((type) => ({ value: type, label: t(`ops.txType.${type}` as MessageKey) })),
            ]}
          />
          <Segmented<Period>
            label={t("dashboard.period")}
            value={period}
            onChange={(value) => {
              setPeriod(value)
              setPage(1)
            }}
            options={[
              { value: "7", label: t("dashboard.periodDays", { days: 7 }) },
              { value: "30", label: t("dashboard.periodDays", { days: 30 }) },
              { value: "all", label: t("insights.bookings.everything") },
            ]}
          />
          <Popover>
            <PopoverTrigger asChild>
              <Button variant="outline" size="icon" className="relative" aria-label={t("insights.bookings.filter")} title={t("insights.bookings.filter")}>
                <Filter />
                {ticked ? (
                  <span className="bg-pri tabular absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-xs text-white dark:text-[#0e0f11]">
                    {ticked}
                  </span>
                ) : null}
              </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-72">
              <label className="grid gap-1 text-xs font-medium">
                {t("transactions.from")}
                <Input type="date" value={from} max={to || undefined} onChange={(e) => setDay("from", e.target.value)} />
              </label>
              <label className="grid gap-1 text-xs font-medium">
                {t("transactions.to")}
                <Input type="date" value={to} min={from || undefined} onChange={(e) => setDay("to", e.target.value)} />
              </label>
              <fieldset className="grid gap-1">
                <legend className="mb-1 text-xs font-medium">{t("transactions.typeFilterLabel")}</legend>
                {TRANSACTION_TYPES.map((type) => (
                  <label key={type} className="flex min-h-10 cursor-pointer items-center gap-3 text-sm">
                    <Checkbox
                      checked={types.includes(type)}
                      onCheckedChange={() => {
                        setPage(1)
                        setTypes((prev) => (prev.includes(type) ? prev.filter((x) => x !== type) : [...prev, type]))
                      }}
                    />
                    {t(`ops.txType.${type}` as MessageKey)}
                  </label>
                ))}
              </fieldset>
            </PopoverContent>
          </Popover>
        </div>

        {isLoading ? (
          <ListLoading rows={10} />
        ) : error && !data ? (
          <QueryError error={error} onRetry={() => void refetch()} />
        ) : data && days.length ? (
          <div className={isFetching ? "opacity-70 transition-opacity" : ""}>
            {days.map(({ day, rows }, i) => (
              <section key={day}>
                <h2 className="flex items-baseline justify-between gap-4 pt-8 pb-1 text-sm font-medium">
                  <span>{dayTitle(t, day)}</span>
                  {complete(i) ? (
                    <span className="text-muted-foreground tabular font-normal">
                      {formatSignedMoney(
                        rows.reduce((sum, tx) => sum + tx.amount, 0),
                        rows[0]!.currency,
                      )}
                    </span>
                  ) : null}
                </h2>
                <ul>
                  {rows.map((tx) => (
                    <LedgerRow key={tx.id} tx={tx} onReverse={tx.reversible && can("transactions.reverse") ? () => setReversing(tx.id) : undefined} />
                  ))}
                </ul>
              </section>
            ))}
            <PaginationBar page={data.meta} onPageChange={setPage} />
          </div>
        ) : (
          <EmptyState
            icon={ArrowLeftRight}
            title={t("transactions.emptyTitle")}
            description={t("transactions.emptyDescription")}
            action={
              period !== "all" ? (
                <Button
                  variant="outline"
                  onClick={() => {
                    setPeriod("all")
                    setPage(1)
                  }}
                >
                  {t("insights.bookings.showAll")}
                </Button>
              ) : undefined
            }
          />
        )}
      </Panel>

      <ReasonDialog
        open={reversing !== null}
        onOpenChange={(o) => !o && setReversing(null)}
        title={t("transactions.reverseTitle")}
        suggestions={[t("transactions.reason.wrongAmount"), t("transactions.reason.wrongVoucher"), t("transactions.reason.guestCancelled")]}
        description={t("transactions.reverseDescription")}
        confirmLabel={t("transactions.reverse")}
        destructive
        pending={reverse.isPending}
        onConfirm={async (reason) => {
          if (!reversing) return
          try {
            await reverse.mutateAsync({ id: reversing, reason })
            toast.success(t("transactions.reversedToast"))
            setReversing(null)
          } catch (e) {
            toast.error(errorMessage(e))
          }
        }}
      />
    </div>
  )
}

export default function TransactionsPage() {
  return (
    <RequirePermission permission="transactions.view">
      <TransactionsContent />
    </RequirePermission>
  )
}

/**
 * Who booked it: the person; for a POS till (no person) the staff name the till sent ("Kasse: Max") or else the till
 * itself (audit H4 of the POS interface).
 */
function actorName(tx: { user?: { name: string } | null; device?: { name: string } | null; note?: string | null }): string | null {
  if (tx.user) return tx.user.name
  const staff = tx.note?.startsWith("Kasse: ") ? tx.note.slice("Kasse: ".length) : null
  return staff ?? tx.device?.name ?? null
}
