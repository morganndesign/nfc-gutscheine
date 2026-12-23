"use client"

import { useRef, useState } from "react"
import { CircleCheck, Loader2, ScanLine, Search, Star } from "lucide-react"
import { toast } from "sonner"
import { PageHeader } from "@/components/common/page-header"
import { Avatar } from "@/components/design/avatar"
import { Panel } from "@/components/design/panel"
import { Chip, IconChip } from "@/components/design/tag"
import { RequirePermission } from "@/components/layout/auth-guard"
import { CardBooking } from "@/components/loyalty/card-booking"
import { GuestSearch } from "@/components/loyalty/guest-search"
import { OneCardTill } from "@/components/loyalty/one-card-till"
import { loyaltyAmount } from "@/components/loyalty/units"
import { QrScanner } from "@/components/waiter/qr-scanner"
import { WaiterTerminal } from "@/components/waiter/terminal"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { errorMessage, newIdempotencyKey } from "@/lib/api/client"
import { useLoyaltyInsights } from "@/lib/api/insights"
import { useEarn, useRedeemReward, useScanCard } from "@/lib/api/loyalty"
import type { LoyaltyCard, OneCardView } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

/** The printed QR of a gift voucher (PrintableQrService::PREFIX). */
const PAPER_VOUCHER_PREFIX = "GCPV1."

/**
 * The till for loyalty cards: scan the QR on the guest's phone, then book stamps, points or a reward. Every booking
 * carries an idempotency key that is kept until it succeeds, so a retry after a network error never books twice.
 *
 * A printed gift voucher scanned here is redeemed here too (the separate web till may be hidden, decision
 * 2026-12-19), so one screen takes every QR a guest brings.
 */
function ScanContent() {
  const t = useT()
  const { user, can } = useAuth()
  const canRedeemPaper = can("vouchers.redeem") && !!user?.modules.includes("vouchers")
  const [paperVoucher, setPaperVoucher] = useState<string | null>(null)
  const scan = useScanCard()
  const earn = useEarn()
  const redeem = useRedeemReward()
  const [code, setCode] = useState("")
  const [camera, setCamera] = useState(false)
  const [card, setCard] = useState<LoyaltyCard | null>(null)
  // One card for everything (trial): all the guest's programs and the money; null when the restaurant has it off.
  const [oneCard, setOneCard] = useState<OneCardView | null>(null)
  // The stamps given last land on the card one after the other.
  const [fresh, setFresh] = useState(0)
  const [done, setDone] = useState<string | null>(null)
  const pendingKey = useRef<{ action: string; key: string } | null>(null)

  // One key per intended booking: the same action retried keeps its key, a different one gets a new key.
  const keyFor = (action: string) => {
    if (pendingKey.current?.action !== action) pendingKey.current = { action, key: newIdempotencyKey() }
    return pendingKey.current.key
  }

  const lookUp = async (value: string) => {
    const trimmed = value.trim()
    if (!trimmed) return
    setDone(null)
    // A printed voucher's QR: the bare code, or its gift link (…/gift#GCPV1.…, decision 2026-12-20).
    if (trimmed.startsWith(PAPER_VOUCHER_PREFIX) || trimmed.includes(`/gift#${PAPER_VOUCHER_PREFIX}`)) {
      setCard(null)
      setOneCard(null)
      if (canRedeemPaper) setPaperVoucher(trimmed)
      else toast.error(t("loyalty.scan.paperVoucherNotAllowed"))
      return
    }
    try {
      const r = await scan.mutateAsync(trimmed)
      setCode(trimmed)
      setCard(r.data)
      setOneCard(r.one_card ?? null)
      setFresh(0)
      pendingKey.current = null
    } catch (err) {
      setCard(null)
      setOneCard(null)
      toast.error(errorMessage(err))
    }
  }

  const reset = () => {
    setPaperVoucher(null)
    setCode("")
    setCard(null)
    setOneCard(null)
    setFresh(0)
    setDone(null)
    pendingKey.current = null
  }

  const type = card?.program?.type
  const busy = earn.isPending || redeem.isPending
  // A typed card number gives stamps or points; rewards need the scanned QR (decision 2026-12-17).
  const byNumber = /^\d{8}$/.test(code.replace(/\s+/g, ""))
  const canSearch = can("loyalty.view")
  const today = useLoyaltyInsights(undefined, canSearch).data?.today

  const book = async (booking: { count: number } | { spend: number }): Promise<boolean> => {
    if (!card) return false
    const action = "count" in booking ? `stamps:${booking.count}` : `points:${booking.spend}`
    try {
      const r = await earn.mutateAsync({ code, ...booking, idempotencyKey: keyFor(action) })
      pendingKey.current = null
      setCard(r.card)
      setFresh(r.data.amount)
      setDone(t("loyalty.scan.earned", { amount: loyaltyAmount(t, type, r.data.amount), balance: loyaltyAmount(t, type, r.card.balance) }))
      return true
    } catch (err) {
      toast.error(errorMessage(err))
      return false
    }
  }

  const name = card?.customer?.full_name || card?.customer?.email || card?.number || ""
  const required = card?.program?.stamps_required ?? 0

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("nav.loyaltyScan")}
        description={t("loyalty.scan.description")}
        actions={
          today ? (
            <>
              <Chip label={t("insights.bookings.todayTitle")}>{t("insights.till.stamps", { count: today.stamps })}</Chip>
              <Chip label={t("insights.bookings.todayTitle")}>{t("insights.till.rewards", { count: today.rewards })}</Chip>
            </>
          ) : null
        }
      />

      <div className="gx-grid">
        <Panel className="gx-c5 gx-w gap-6 self-start">
          {camera ? (
            <div className="space-y-3">
              <QrScanner
                onResult={(value) => {
                  setCamera(false)
                  void lookUp(value)
                }}
                onError={(message) => {
                  setCamera(false)
                  toast.error(message)
                }}
              />
              <Button variant="outline" className="w-full" onClick={() => setCamera(false)}>
                {t("common.cancel")}
              </Button>
            </div>
          ) : (
            <button type="button" className="gx-scan focus-visible:ring-ring/50 outline-none focus-visible:ring-3" onClick={() => setCamera(true)}>
              <span className="grid justify-items-center gap-4">
                <ScanLine className="size-8" aria-hidden />
                {t("insights.till.camera")}
              </span>
            </button>
          )}
          <form method="post"
            className="space-y-2"
            onSubmit={(e) => {
              e.preventDefault()
              void lookUp(code)
            }}
          >
            <Label htmlFor="loyalty-code">{t(canSearch ? "insights.till.search" : "loyalty.scan.codeLabel")}</Label>
            <div className="flex gap-2">
              <Input
                id="loyalty-code"
                value={code}
                onChange={(e) => setCode(e.target.value)}
                placeholder={t("loyalty.scan.codePlaceholder")}
                autoComplete="off"
                // Another code belongs to another card.
                readOnly={!!card}
                autoFocus
              />
              <Button type="submit" variant="outline" disabled={!code.trim() || !!card || scan.isPending}>
                {scan.isPending ? <Loader2 className="animate-spin" /> : <Search />}
                <span className="sr-only sm:not-sr-only">{t("loyalty.scan.find")}</span>
              </Button>
            </div>
          </form>
          {canSearch ? <GuestSearch search={card ? "" : code} disabled={scan.isPending} onPick={(picked) => void lookUp(picked.number)} /> : null}
        </Panel>

        <div className="gx-c7 gx-w max-lg:order-none">
          {paperVoucher ? (
            <Panel order={1} className="min-h-[32rem] gap-4">
              <WaiterTerminal initialCredential={paperVoucher} onExit={reset} />
              <Button variant="outline" className="w-full" onClick={reset}>
                {t("loyalty.scan.backToCards")}
              </Button>
            </Panel>
          ) : !card ? (
            <Panel order={1} className="h-full">
              <div className="grid min-h-76 flex-1 place-content-center justify-items-center gap-2 text-center">
                <IconChip tone="pri" className="size-16 rounded-[24px]">
                  <Star className="size-6" />
                </IconChip>
                <h2 className="font-semibold">{t("insights.till.emptyTitle")}</h2>
                <p className="text-muted-foreground">{t("insights.till.emptyText")}</p>
              </div>
            </Panel>
          ) : oneCard ? (
            <OneCardTill code={code} view={oneCard} onView={setOneCard} onNext={reset} />
          ) : (
            <Panel order={1} className="gap-6">
              <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex min-w-0 items-center gap-4">
                  <Avatar name={name} seed={card.customer?.id} />
                  <div className="min-w-0">
                    <h2 className="truncate font-semibold">{name}</h2>
                    <p className="tabular text-muted-foreground text-xs">{t("insights.till.card", { number: card.number })}</p>
                  </div>
                </div>
                <Button variant="outline" onClick={reset}>
                  {t("loyalty.scan.next")}
                </Button>
              </div>
              {done ? (
                <p className="text-grn-ink flex items-center gap-2 rounded-2xl bg-[color-mix(in_srgb,var(--grn)_12%,var(--card))] px-4 py-3" role="status">
                  <CircleCheck className="size-5 shrink-0" /> {done}
                </p>
              ) : null}
              <CardBooking
                key={card.id}
                card={card}
                busy={busy}
                byNumber={byNumber}
                fresh={type === "stamps" ? fresh : 0}
                celebrate={type === "stamps" && fresh > 0 && required > 0 && card.balance >= required && card.balance - fresh < required}
                onStamps={(count) => void book({ count })}
                onPoints={(spend) => book({ spend })}
                onReward={async (r) => {
                  try {
                    const res = await redeem.mutateAsync({ code, rewardId: r.id, idempotencyKey: keyFor(`redeem:${r.id}`) })
                    pendingKey.current = null
                    setFresh(0)
                    setCard(res.card)
                    setDone(t("loyalty.scan.redeemedToast", { name: r.name }))
                  } catch (err) {
                    toast.error(errorMessage(err))
                  }
                }}
              />
            </Panel>
          )}
        </div>
      </div>
    </div>
  )
}

export default function LoyaltyScanPage() {
  return (
    <RequirePermission permission="loyalty.stamp">
      <ScanContent />
    </RequirePermission>
  )
}
