"use client"

import { use, useState } from "react"
import Link from "next/link"
import { ArrowDown, ArrowUp, CheckCircle2, Clock, Loader2, Lock, LockOpen, MoreHorizontal, Pencil, QrCode, RotateCcw, Undo2 } from "lucide-react"
import { toast } from "sonner"
import { LoyaltyBadge, OnlineBadge, StatusBadge, displayStatus } from "@/components/common/status-badge"
import { useConfirm } from "@/components/common/confirm"
import { PAYMENT_METHOD_LABELS } from "@/components/vouchers/payment-fields"
import { ReasonDialog } from "@/components/common/reason-dialog"
import { VoucherVisual } from "@/components/vouchers/voucher-visual"
import { VoucherHistory } from "@/components/vouchers/voucher-history"
import { VoucherBalancePanel } from "@/components/vouchers/voucher-balance-panel"
import { voucherMedium } from "@/components/vouchers/voucher-medium"
import { EditVoucherDialog } from "@/components/vouchers/edit-voucher-dialog"
import { RefundDialog } from "@/components/vouchers/refund-dialog"
import { ReissueDialog } from "@/components/vouchers/reissue-dialog"
import { ReloadDialog } from "@/components/vouchers/reload-dialog"
import { BackLink, PageHeader } from "@/components/common/page-header"
import { Panel } from "@/components/design/panel"
import { RequirePermission } from "@/components/layout/auth-guard"
import { featureHidden } from "@/components/layout/nav"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { useCancelSale, useReinstateVoucher, useVoucher, useVoucherAction } from "@/lib/api/hooks"
import { errorMessage, newIdempotencyKey } from "@/lib/api/client"
import { CANCEL_CODES, forgetPendingKey, isUncertainOutcome, pendingKey, rememberPendingKey } from "@/lib/outcome"
import type { Voucher } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatDate, formatDateTime, formatRelative, todayInput } from "@/lib/format"
import { formatMoney } from "@/lib/money"
import { useDocumentTitle } from "@/hooks/use-document-title"
import { useT } from "@/lib/i18n"

type DialogName = "reload" | "block" | "expire" | "reinstate" | "edit" | "refund" | "cancel" | "reissue" | null

function Detail({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-4 border-t py-2 text-sm">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="min-w-0 text-right [overflow-wrap:anywhere]">{children}</dd>
    </div>
  )
}

/** Owner only: an expired voucher becomes usable again with its full balance (it was never written off). */
function ReinstateDialog({ voucher, open, onOpenChange }: { voucher: Voucher; open: boolean; onOpenChange: (o: boolean) => void }) {
  const t = useT()
  const reinstate = useReinstateVoucher(voucher.id)
  const [reason, setReason] = useState("")
  const [expiresOn, setExpiresOn] = useState("")

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("vouchers.reinstate.title")}</DialogTitle>
          <DialogDescription>{t("vouchers.reinstate.description", { amount: formatMoney(voucher.balance, voucher.currency) })}</DialogDescription>
        </DialogHeader>
        <form method="post"
          className="space-y-4"
          onSubmit={async (e) => {
            e.preventDefault()
            try {
              await reinstate.mutateAsync({ reason, expires_on: expiresOn || null })
              toast.success(t("vouchers.reinstate.done"))
              onOpenChange(false)
            } catch (err) {
              toast.error(errorMessage(err))
            }
          }}
        >
          <div className="space-y-2">
            <Label htmlFor="reinstate-reason">{t("vouchers.field.reason")}</Label>
            <Input id="reinstate-reason" required minLength={3} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} />
          </div>
          <div className="space-y-2">
            <Label htmlFor="reinstate-expiry">{t("vouchers.reinstate.newLastDay")}</Label>
            <Input id="reinstate-expiry" type="date" min={todayInput(1)} value={expiresOn} onChange={(e) => setExpiresOn(e.target.value)} />
            <p className="text-muted-foreground text-xs">{t("vouchers.reinstate.leaveEmpty")}</p>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={reason.trim().length < 3 || reinstate.isPending}>
              {reinstate.isPending ? <Loader2 className="animate-spin" /> : null} {t("vouchers.detail.reinstate")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function VoucherDetail({ voucher }: { voucher: Voucher }) {
  const { user, can } = useAuth()
  const t = useT()
  const confirm = useConfirm()
  const [dialog, setDialog] = useState<DialogName>(null)
  const action = useVoucherAction(voucher.id)
  const settings = user?.restaurant?.settings
  const canReload = can("vouchers.reload") && voucher.status === "active" && !voucher.is_expired && !!settings?.allow_reload

  const canBlock = can("vouchers.block") && voucher.status !== "blocked" && voucher.status !== "refunded"
  const canUnblock = can("vouchers.unblock") && voucher.status === "blocked"
  const shown = displayStatus(voucher)
  // Redeeming needs the guest's QR code: the button opens the till this person works with.
  const till = !can("vouchers.redeem")
    ? null
    : user?.modules.includes("loyalty") && can("loyalty.stamp")
      ? "/loyalty/scan"
      : featureHidden(user, "web_till")
        ? null
        : "/waiter"

  const run = async (name: "unblock" | "block" | "expire", reason?: string, message?: string) => {
    try {
      await action.mutateAsync({ action: name, reason })
      toast.success(message ?? t("vouchers.updated"))
      setDialog(null)
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  const unblock = async () => {
    const ok = await confirm({
      title: t("vouchers.unblock.title"),
      description: t("vouchers.unblock.description"),
      confirmLabel: t("vouchers.detail.unblock"),
    })
    if (ok) await run("unblock", undefined, t("vouchers.unblock.done"))
  }

  // A sale booked by mistake: unused, sold today, the seller only within 15 minutes (the server decides, audit Q5).
  const salePayment = voucher.payments?.length === 1 ? voucher.payments[0] : undefined
  const cancellable = voucher.can_cancel_sale === true && !!salePayment
  const needsStornoReference = salePayment?.method === "card_terminal" || salePayment?.method === "bank_transfer"
  const [stornoReference, setStornoReference] = useState("")
  const cancelSale = useCancelSale()
  // One key per cancellation: a retry after a lost answer is the same request, never a second one (audit Q4).
  const cancelScope = `cancel:${voucher.id}`
  const [cancelKey] = useState(() => pendingKey(cancelScope) ?? newIdempotencyKey())
  const [cancelUncertain, setCancelUncertain] = useState(false)

  useDocumentTitle(voucher.voucher_number_formatted)

  const activeQr = voucher.media?.find((m) => m.type === "printable_qr" && m.status === "active")
  const activeCard = voucher.media?.find((m) => m.type === "nfc_card" && m.status === "active")
  // One card for everything: the money sits on the guest's Wallet card instead of a printed QR.
  const onWalletCard = voucher.media?.find((m) => m.type === "wallet" && m.status === "active")
  const earlierCards = voucher.media?.filter((m) => m.type === "nfc_card" && m.status === "revoked") ?? []

  return (
    <div className="space-y-6">
      <PageHeader
        back={<BackLink href="/vouchers">{t("vouchers.title")}</BackLink>}
        title={
          <span className="flex flex-wrap items-center gap-2">
            <span className="card-number text-2xl leading-12 tracking-[-0.01em]">{voucher.voucher_number_formatted}</span>
            <span className="flex flex-wrap items-center gap-2 font-normal tracking-normal">
              <StatusBadge status={shown} />
              {voucher.loyalty ? <LoyaltyBadge /> : null}
              {voucher.online ? <OnlineBadge /> : null}
            </span>
          </span>
        }
        description={
          voucher.card_pickup
            ? voucher.card_pickup.open
              ? t("online.voucher.pickupOpen", {
                  date: voucher.card_pickup.from
                    ? new Date(voucher.card_pickup.from).toLocaleString(undefined, { dateStyle: "short", timeStyle: "short" })
                    : "",
                })
              : t("online.voucher.pickupDone")
            : undefined
        }
        actions={
          <>
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button variant="outline" size="icon" aria-label={t("vouchers.detail.moreActions")}>
                  <MoreHorizontal />
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" className="w-52">
                {can("vouchers.update") ? (
                  <DropdownMenuItem onSelect={() => setDialog("edit")}>
                    <Pencil /> {t("vouchers.detail.editDetails")}
                  </DropdownMenuItem>
                ) : null}
                {can("vouchers.reissue") && voucher.kind === "digital" && voucher.status !== "refunded" ? (
                  <DropdownMenuItem onSelect={() => setDialog("reissue")}>
                    <QrCode /> {t("vouchers.detail.newQr")}
                  </DropdownMenuItem>
                ) : null}
                <DropdownMenuSeparator />
                {canUnblock ? (
                  <DropdownMenuItem onSelect={() => void unblock()}>
                    <CheckCircle2 /> {t("vouchers.detail.unblock")}
                  </DropdownMenuItem>
                ) : null}
                {can("vouchers.reinstate") && voucher.status === "expired" ? (
                  <DropdownMenuItem onSelect={() => setDialog("reinstate")}>
                    <RotateCcw /> {t("vouchers.detail.reinstate")}
                  </DropdownMenuItem>
                ) : null}
                {cancellable ? (
                  <DropdownMenuItem variant="destructive" onSelect={() => setDialog("cancel")}>
                    <Undo2 /> {t("vouchers.detail.cancelSaleMenu")}
                  </DropdownMenuItem>
                ) : null}
                {(voucher.refundable ?? 0) > 0 ? (
                  <DropdownMenuItem variant="destructive" onSelect={() => setDialog("refund")}>
                    <Undo2 /> {t("vouchers.detail.refundMenu")}
                  </DropdownMenuItem>
                ) : null}
                {canBlock ? (
                  <DropdownMenuItem variant="destructive" onSelect={() => setDialog("block")}>
                    <Lock /> {t("vouchers.detail.block")}
                  </DropdownMenuItem>
                ) : null}
                {can("vouchers.expire") && voucher.status === "active" ? (
                  <DropdownMenuItem variant="destructive" onSelect={() => setDialog("expire")}>
                    <Clock /> {t("vouchers.detail.expireNow")}
                  </DropdownMenuItem>
                ) : null}
              </DropdownMenuContent>
            </DropdownMenu>
            {canBlock ? (
              <Button variant="outline" onClick={() => setDialog("block")}>
                <Lock /> {t("vouchers.detail.block")}
              </Button>
            ) : null}
            {canUnblock ? (
              <Button variant="outline" onClick={() => void unblock()}>
                <LockOpen /> {t("vouchers.detail.unblock")}
              </Button>
            ) : null}
            {canReload ? (
              <Button variant="outline" onClick={() => setDialog("reload")}>
                <ArrowUp /> {t("vouchers.detail.reload")}
              </Button>
            ) : null}
            {till && shown === "active" ? (
              <Button asChild>
                <Link href={till} title={t("insights.voucher.redeemHint")}>
                  <ArrowDown /> {t("insights.voucher.redeem")}
                </Link>
              </Button>
            ) : null}
          </>
        }
      />

      {voucher.status === "blocked" && voucher.blocked_reason ? (
        <div className="text-destructive rounded-lg bg-[color-mix(in_srgb,var(--red)_12%,var(--card))] px-4 py-3 text-sm">
          {t("vouchers.detail.blockedBanner", { when: formatRelative(voucher.blocked_at), reason: voucher.blocked_reason })}
        </div>
      ) : null}
      {voucher.status === "expired" ? (
        <div className="text-amber rounded-lg bg-[color-mix(in_srgb,var(--amber)_12%,var(--card))] px-4 py-3 text-sm">
          {t(can("vouchers.reinstate") ? "vouchers.detail.expiredBanner" : "vouchers.detail.expiredBannerOwner", {
            when: formatRelative(voucher.expired_at),
            amount: formatMoney(voucher.balance, voucher.currency),
          })}
        </div>
      ) : null}

      <div className="gx-grid">
        <div className="gx-c5 gx-w grid content-start gap-4">
          <VoucherVisual
            restaurantName={user?.restaurant?.name ?? ""}
            medium={voucherMedium(voucher)}
            balance={voucher.balance}
            currency={voucher.currency}
            holder={voucher.recipient_name ?? voucher.customer?.full_name}
            last4={voucher.voucher_number.slice(-4)}
            muted={shown !== "active"}
          />
          <Panel
            title={t("vouchers.detail.details")}
            aside={
              can("vouchers.update") ? (
                <Button variant="outline" size="sm" onClick={() => setDialog("edit")}>
                  <Pencil /> {t("common.edit")}
                </Button>
              ) : null
            }
          >
            <dl className="mt-4">
              <Detail label={t("vouchers.col.balance")}>{formatMoney(voucher.balance, voucher.currency)}</Detail>
              <Detail label={t("vouchers.detail.initialValue")}>{formatMoney(voucher.initial_value, voucher.currency)}</Detail>
              <Detail label={t("vouchers.detail.reloaded")}>{formatMoney(voucher.total_loaded - voucher.initial_value, voucher.currency)}</Detail>
              <Detail label={t("vouchers.detail.redeemed")}>{formatMoney(voucher.total_redeemed, voucher.currency)}</Detail>
              <Detail label={t("vouchers.detail.kind")}>{voucher.kind === "digital" ? t("vouchers.detail.kindDigital") : t("vouchers.detail.card")}</Detail>
              {voucher.kind === "digital" ? (
                <Detail label={t("vouchers.detail.qrCode")}>
                  {onWalletCard ? (
                    onWalletCard.loyalty_card_id && can("loyalty.view") ? (
                      <Link href={`/loyalty/cards/${onWalletCard.loyalty_card_id}`} className="underline-offset-4 hover:underline">
                        {t("vouchers.detail.onWalletCard")}
                      </Link>
                    ) : (
                      t("vouchers.detail.onWalletCard")
                    )
                  ) : activeQr ? (
                    t("vouchers.detail.qrActiveSince", { date: formatDate(activeQr.created_at) })
                  ) : (
                    t("vouchers.detail.noActiveQr")
                  )}
                </Detail>
              ) : (
                <Detail label={t("vouchers.detail.card")}>
                  {activeCard?.card_number ? (
                    <Link href={`/cards?search=${encodeURIComponent(activeCard.card_number)}`} className="font-mono underline-offset-4 hover:underline">
                      {activeCard.card_number}
                    </Link>
                  ) : (
                    t("vouchers.detail.noActiveCard")
                  )}
                  {earlierCards.length ? (
                    <span className="text-muted-foreground block text-xs">
                      {t("vouchers.detail.replaced", { cards: earlierCards.map((m) => m.card_number).join(", ") })}
                    </span>
                  ) : null}
                </Detail>
              )}
              {voucher.gift_deliveries?.length ? (
                <Detail label={t("gift.detail.label")}>
                  {voucher.gift_deliveries.map((d, i) => (
                    <span key={i} className="block">
                      {d.email}
                      <span className="text-muted-foreground block text-xs">
                        {d.status === "sent"
                          ? t("gift.detail.sent", { date: formatDate(d.sent_at) })
                          : d.status === "pending"
                            ? d.send_on
                              ? t("gift.detail.scheduled", { date: formatDate(d.send_on) })
                              : t("gift.detail.sending")
                            : d.status === "cancelled"
                              ? t("gift.detail.cancelled")
                              : t("gift.detail.failed")}
                      </span>
                    </span>
                  ))}
                </Detail>
              ) : null}
              <Detail label={t("vouchers.detail.validUntil")}>
                <span className={voucher.is_expired ? "text-amber" : undefined}>
                  {voucher.expires_at ? formatDate(voucher.expires_at) : t("vouchers.noExpiry")}
                </span>
              </Detail>
              <Detail label={t("vouchers.col.customer")}>
                {voucher.customer ? (
                  <Link href={`/customers/${voucher.customer.id}`} className="hover:underline">
                    {voucher.customer.full_name}
                  </Link>
                ) : (
                  t("vouchers.anonymous")
                )}
              </Detail>
              <Detail label={t("vouchers.field.recipient")}>{voucher.recipient_name ?? t("common.none")}</Detail>
              <Detail label={t("vouchers.detail.sold")}>
                {formatDateTime(voucher.created_at)}
                {voucher.issued_by ? (
                  <span className="text-muted-foreground block text-xs font-normal">{t("vouchers.detail.soldBy", { name: voucher.issued_by.name })}</span>
                ) : null}
              </Detail>
              <Detail label={t("vouchers.detail.lastUsed")}>{voucher.last_used_at ? formatRelative(voucher.last_used_at) : t("common.never")}</Detail>
            </dl>
            {voucher.notes ? <p className="bg-surface text-muted-foreground mt-3 rounded-xl p-3 text-sm whitespace-pre-line">{voucher.notes}</p> : null}
          </Panel>
          {voucher.payments?.length ? (
            <Panel title={t("vouchers.detail.payments")} order={1}>
              <dl className="mt-4">
                {voucher.payments.map((p) => (
                  <Detail key={p.id} label={`${formatDateTime(p.created_at)} · ${t(PAYMENT_METHOD_LABELS[p.method])}`}>
                    {formatMoney(p.amount, p.currency)}
                    {p.reference ? (
                      <span className="text-muted-foreground block text-xs font-normal">{t("vouchers.ref", { reference: p.reference })}</span>
                    ) : null}
                    {p.reason ? <span className="text-muted-foreground block text-xs font-normal">{p.reason}</span> : null}
                  </Detail>
                ))}
              </dl>
            </Panel>
          ) : null}
        </div>

        <div className="gx-c7 gx-w grid content-start gap-4">
          <VoucherBalancePanel voucher={voucher} />
          <Panel title={t("vouchers.history.title")} order={2}>
            <dl className="mt-4 mb-2 grid grid-cols-3 gap-4">
              {(
                [
                  [t("vouchers.detail.sold"), voucher.initial_value],
                  [t("vouchers.detail.reloaded"), voucher.total_loaded - voucher.initial_value],
                  [t("vouchers.detail.redeemed"), voucher.total_redeemed],
                ] as const
              ).map(([label, value]) => (
                <div key={label} className="flex min-w-0 flex-col-reverse justify-end">
                  <dt className="text-muted-foreground text-xs">{label}</dt>
                  <dd className="tabular text-base font-semibold sm:text-2xl sm:leading-8 sm:tracking-[-0.025em]">{formatMoney(value, voucher.currency)}</dd>
                </div>
              ))}
            </dl>
            <VoucherHistory voucherId={voucher.id} currency={voucher.currency} />
          </Panel>
        </div>
      </div>

      <ReloadDialog
        voucherId={voucher.id}
        balance={voucher.balance}
        maxBalance={settings?.max_voucher_balance ?? voucher.balance}
        currency={voucher.currency}
        loyalty={voucher.loyalty}
        open={dialog === "reload"}
        onOpenChange={(o) => setDialog(o ? "reload" : null)}
      />
      {dialog === "edit" ? <EditVoucherDialog voucher={voucher} open onOpenChange={(o) => setDialog(o ? "edit" : null)} /> : null}
      {dialog === "reissue" ? <ReissueDialog voucher={voucher} open onOpenChange={(o) => setDialog(o ? "reissue" : null)} /> : null}
      {dialog === "refund" ? <RefundDialog voucher={voucher} open onOpenChange={(o) => setDialog(o ? "refund" : null)} /> : null}
      {dialog === "reinstate" ? <ReinstateDialog voucher={voucher} open onOpenChange={(o) => setDialog(o ? "reinstate" : null)} /> : null}
      <ReasonDialog
        open={dialog === "cancel"}
        onOpenChange={(o) => setDialog(o ? "cancel" : null)}
        title={t("vouchers.cancelSale.title")}
        description={
          salePayment?.method === "complimentary"
            ? t("vouchers.cancelSale.descriptionComplimentary", { amount: formatMoney(voucher.balance, voucher.currency) })
            : t("vouchers.cancelSale.description", {
                amount: formatMoney(voucher.balance, voucher.currency),
                method: salePayment ? t(PAYMENT_METHOD_LABELS[salePayment.method]) : "",
              })
        }
        suggestions={[t("vouchers.reason.wrongAmount"), t("vouchers.reason.wrongVoucherType"), t("vouchers.reason.guestChangedMind")]}
        confirmLabel={t("vouchers.cancelSale.title")}
        destructive
        pending={cancelSale.isPending}
        onConfirm={async (reason) => {
          if (needsStornoReference && stornoReference.trim() === "") {
            toast.error(t("vouchers.cancelSale.referenceMissing"))
            return
          }
          try {
            await cancelSale.mutateAsync({
              voucherId: voucher.id,
              reason,
              reference: needsStornoReference ? stornoReference.trim() : null,
              idempotencyKey: cancelKey,
            })
            forgetPendingKey(cancelScope)
            setCancelUncertain(false)
            toast.success(t("vouchers.cancelSale.done"))
            setDialog(null)
          } catch (e) {
            if (isUncertainOutcome(e, { unanswered: cancelUncertain, finalCodes: CANCEL_CODES })) {
              rememberPendingKey(cancelScope, cancelKey)
              setCancelUncertain(true)
              toast.error(t("vouchers.cancelSale.uncertain"))
            } else {
              toast.error(errorMessage(e))
            }
          }
        }}
      >
        {needsStornoReference ? (
          <div className="space-y-2">
            <Label htmlFor="storno-reference">
              {salePayment?.method === "card_terminal" ? t("vouchers.cancelSale.terminalReceipt") : t("vouchers.cancelSale.bankReference")}
            </Label>
            <Input id="storno-reference" value={stornoReference} onChange={(e) => setStornoReference(e.target.value)} maxLength={120} />
          </div>
        ) : null}
      </ReasonDialog>
      <ReasonDialog
        open={dialog === "block"}
        onOpenChange={(o) => setDialog(o ? "block" : null)}
        title={t("vouchers.detail.block")}
        suggestions={[t("vouchers.reason.reportedStolen"), t("vouchers.reason.reportedLost"), t("vouchers.reason.suspiciousUse")]}
        description={t("vouchers.block.description")}
        confirmLabel={t("vouchers.detail.block")}
        destructive
        pending={action.isPending}
        onConfirm={(reason) => run("block", reason, t("vouchers.block.done"))}
      />
      <ReasonDialog
        open={dialog === "expire"}
        onOpenChange={(o) => setDialog(o ? "expire" : null)}
        title={t("vouchers.expire.title")}
        description={t("vouchers.expire.description", { amount: formatMoney(voucher.balance, voucher.currency) })}
        confirmLabel={t("vouchers.expire.confirm")}
        destructive
        pending={action.isPending}
        onConfirm={(reason) => run("expire", reason, t("vouchers.expire.done"))}
      />
    </div>
  )
}

function VoucherPageContent({ id }: { id: string }) {
  const t = useT()
  const { data, isLoading, error } = useVoucher(id)
  if (isLoading) {
    return (
      <div className="space-y-6">
        <Skeleton className="h-12 w-72" />
        <div className="gx-grid">
          <Skeleton className="gx-c5 gx-w aspect-[1.586] w-full rounded-2xl" />
          <Skeleton className="gx-c7 gx-w h-96 w-full rounded-2xl" />
        </div>
      </div>
    )
  }
  if (error || !data) return <p className="text-muted-foreground py-16 text-center">{errorMessage(error, t("vouchers.notFound"))}</p>
  return <VoucherDetail voucher={data} />
}

export default function VoucherPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params)
  return (
    <RequirePermission permission="vouchers.view">
      <VoucherPageContent id={id} />
    </RequirePermission>
  )
}
