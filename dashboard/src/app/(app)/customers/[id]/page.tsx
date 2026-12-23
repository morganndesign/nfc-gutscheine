"use client"

import { use, useState } from "react"
import Link from "next/link"
import { EyeOff, Mail, Pencil, Phone } from "lucide-react"
import { toast } from "sonner"
import { StatusBadge, displayStatus } from "@/components/common/status-badge"
import { ReasonDialog } from "@/components/common/reason-dialog"
import { CustomerDialog } from "@/components/common/customer-dialog"
import { QueryError } from "@/components/common/query-error"
import { BackLink, PageHeader } from "@/components/common/page-header"
import { Avatar } from "@/components/design/avatar"
import { MiniCard } from "@/components/design/mini-card"
import { Panel } from "@/components/design/panel"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Button } from "@/components/ui/button"
import { Skeleton } from "@/components/ui/skeleton"
import { useAnonymizeCustomer, useCustomer } from "@/lib/api/hooks"
import { errorMessage } from "@/lib/api/client"
import { useAuth } from "@/lib/auth"
import { formatDate } from "@/lib/format"
import { formatMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"

function CustomerContent({ id }: { id: string }) {
  const { can } = useAuth()
  const { data, isLoading, error, refetch } = useCustomer(id)
  const anonymize = useAnonymizeCustomer(id)
  const [editing, setEditing] = useState(false)
  const [erasing, setErasing] = useState(false)
  const t = useT()

  if (error && !data) return <QueryError error={error} onRetry={() => void refetch()} />
  if (isLoading || !data) return <Skeleton className="h-64 w-full rounded-2xl" />
  const c = data.data

  return (
    <div className="space-y-6">
      <PageHeader
        back={<BackLink href="/customers">{t("nav.customers")}</BackLink>}
        title={
          <span className="flex min-w-0 items-center gap-4">
            <Avatar name={c.anonymized ? "–" : c.full_name} seed={c.id} className="size-12 text-sm" />
            <span className="min-w-0">{c.anonymized ? t("customer.anonymized") : c.full_name}</span>
          </span>
        }
        description={t("customer.since", { date: formatDate(c.created_at) })}
        actions={
          can("customers.manage") && !c.anonymized ? (
            <>
              <Button variant="outline" onClick={() => setEditing(true)}>
                <Pencil /> {t("common.edit")}
              </Button>
              <Button variant="outline" className="text-destructive" onClick={() => setErasing(true)}>
                <EyeOff /> {t("customer.anonymize")}
              </Button>
            </>
          ) : null
        }
      />

      <div className="gx-grid">
        <Panel className="gx-c4 gx-w" title={t("customer.contact")}>
          <div className="mt-4 space-y-3 text-sm">
            <p className="flex items-center gap-3 [overflow-wrap:anywhere]">
              <Mail className="text-muted-foreground size-5 shrink-0" aria-hidden /> {c.email ?? "–"}
            </p>
            <p className="flex items-center gap-3">
              <Phone className="text-muted-foreground size-5 shrink-0" aria-hidden /> {c.phone ?? "–"}
            </p>
            <p className="text-muted-foreground text-xs">{c.marketing_consent ? t("customer.marketingYes") : t("customer.marketingNo")}</p>
            {c.notes ? <p className="bg-surface text-muted-foreground rounded-xl p-3 whitespace-pre-line">{c.notes}</p> : null}
          </div>
        </Panel>
        <Panel
          className="gx-c8 gx-w"
          order={1}
          title={t("customer.vouchersTitle", { amount: formatMoney(c.vouchers_balance ?? 0, data.vouchers[0]?.currency ?? "EUR") })}
        >
          {data.vouchers.length ? (
            <ul className="mt-2">
              {data.vouchers.map((voucher) => {
                const status = displayStatus(voucher)
                return (
                  <li key={voucher.id}>
                    <Link href={`/vouchers/${voucher.id}`} className="gx-row grid-cols-[48px_minmax(0,1fr)_auto_auto]">
                      <MiniCard plastic={voucher.kind === "card"} muted={status !== "active"} />
                      <span className="min-w-0">
                        <span className="card-number block truncate font-medium">{voucher.voucher_number_formatted}</span>
                        <span className="text-muted-foreground block text-xs">
                          {t("ops.col.expires")}: {voucher.expires_at ? formatDate(voucher.expires_at) : t("vouchers.noExpiry")}
                        </span>
                      </span>
                      <StatusBadge status={status} className="max-sm:hidden" />
                      <span className="tabular text-right font-medium">{formatMoney(voucher.balance, voucher.currency)}</span>
                    </Link>
                  </li>
                )
              })}
            </ul>
          ) : (
            <p className="text-muted-foreground py-8 text-center text-sm">{t("customer.noVouchers")}</p>
          )}
        </Panel>
      </div>

      <CustomerDialog
        customer={c}
        open={editing}
        onOpenChange={(o) => {
          setEditing(o)
          if (!o) void refetch()
        }}
      />
      <ReasonDialog
        open={erasing}
        onOpenChange={setErasing}
        title={t("customer.anonymizeTitle")}
        description={t("customer.anonymizeDescription")}
        confirmLabel={t("customer.anonymizeConfirm")}
        destructive
        reasonRequired="none"
        pending={anonymize.isPending}
        onConfirm={async () => {
          try {
            await anonymize.mutateAsync()
            toast.success(t("customer.anonymizedToast"))
            setErasing(false)
            void refetch()
          } catch (e) {
            toast.error(errorMessage(e))
          }
        }}
      />
    </div>
  )
}

export default function CustomerPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params)
  return (
    <RequirePermission permission="customers.view">
      <CustomerContent id={id} />
    </RequirePermission>
  )
}
