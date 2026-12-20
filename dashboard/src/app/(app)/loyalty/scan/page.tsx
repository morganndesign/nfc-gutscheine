"use client"

import { useRef, useState } from "react"
import { Camera, CircleCheck, Gift, Loader2, Search } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { MoneyInput } from "@/components/common/money-input"
import { PageHeader } from "@/components/common/page-header"
import { RequirePermission } from "@/components/layout/auth-guard"
import { OneCardTill } from "@/components/loyalty/one-card-till"
import { loyaltyAmount, pointsFor } from "@/components/loyalty/units"
import { QrScanner } from "@/components/waiter/qr-scanner"
import { WaiterTerminal } from "@/components/waiter/terminal"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { errorMessage, newIdempotencyKey } from "@/lib/api/client"
import { useEarn, useRedeemReward, useScanCard } from "@/lib/api/loyalty"
import type { LoyaltyCard, OneCardView } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"
import { parseMoneyInput } from "@/lib/money"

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
  const confirm = useConfirm()
  const scan = useScanCard()
  const earn = useEarn()
  const redeem = useRedeemReward()
  const [code, setCode] = useState("")
  const [camera, setCamera] = useState(false)
  const [card, setCard] = useState<LoyaltyCard | null>(null)
  // One card for everything (trial): all the guest's programs and the money; null when the restaurant has it off.
  const [oneCard, setOneCard] = useState<OneCardView | null>(null)
  const [bill, setBill] = useState("")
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
      setBill("")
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
    setBill("")
    setDone(null)
    pendingKey.current = null
  }

  const type = card?.program?.type
  const spend = parseMoneyInput(bill)
  const points = spend !== null && card?.program?.points_per_unit ? pointsFor(spend, card.program.points_per_unit) : 0
  const busy = earn.isPending || redeem.isPending
  // A typed card number gives stamps or points; rewards need the scanned QR (decision 2026-12-17).
  const byNumber = /^\d{8}$/.test(code.replace(/\s+/g, ""))

  const book = async (count?: number) => {
    if (!card) return
    const action = count !== undefined ? `stamps:${count}` : `points:${spend}`
    try {
      const r = await earn.mutateAsync({ code, count, spend: count === undefined ? (spend ?? undefined) : undefined, idempotencyKey: keyFor(action) })
      pendingKey.current = null
      setCard(r.card)
      setBill("")
      setDone(t("loyalty.scan.earned", { amount: loyaltyAmount(t, type, r.data.amount), balance: loyaltyAmount(t, type, r.card.balance) }))
    } catch (err) {
      toast.error(errorMessage(err))
    }
  }

  return (
    <div className="mx-auto max-w-xl space-y-6">
      <PageHeader title={t("nav.loyaltyScan")} description={t("loyalty.scan.description")} />

      {paperVoucher ? (
        <div className="flex min-h-[32rem] flex-col gap-4">
          <WaiterTerminal initialCredential={paperVoucher} onExit={reset} />
          <Button variant="outline" size="lg" className="h-12 w-full rounded-2xl" onClick={reset}>
            {t("loyalty.scan.backToCards")}
          </Button>
        </div>
      ) : camera ? (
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
      ) : !card ? (
        <Card>
          <CardContent className="space-y-4 pt-6">
            <Button size="lg" className="h-14 w-full rounded-2xl text-base" onClick={() => setCamera(true)}>
              <Camera /> {t("loyalty.scan.camera")}
            </Button>
            <form method="post"
              className="space-y-2"
              onSubmit={(e) => {
                e.preventDefault()
                void lookUp(code)
              }}
            >
              <Label htmlFor="loyalty-code">{t("loyalty.scan.codeLabel")}</Label>
              <div className="flex gap-2">
                <Input
                  id="loyalty-code"
                  value={code}
                  onChange={(e) => setCode(e.target.value)}
                  placeholder={t("loyalty.scan.codePlaceholder")}
                  autoComplete="off"
                  autoFocus
                  className="font-mono"
                />
                <Button type="submit" variant="outline" disabled={!code.trim() || scan.isPending}>
                  {scan.isPending ? <Loader2 className="animate-spin" /> : <Search />}
                  <span className="sr-only sm:not-sr-only">{t("loyalty.scan.find")}</span>
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      ) : oneCard ? (
        <div className="space-y-4">
          <OneCardTill code={code} view={oneCard} onView={setOneCard} />
          <Button variant="outline" size="lg" className="h-12 w-full rounded-2xl" onClick={reset}>
            {t("loyalty.scan.next")}
          </Button>
        </div>
      ) : (
        <div className="space-y-4">
          <Card className="overflow-hidden">
            <div className="h-2" style={{ background: card.program?.color }} />
            <CardContent className="space-y-1 pt-4">
              <p className="text-muted-foreground text-sm">
                {card.program?.name} · {card.number}
              </p>
              <p className="text-lg font-semibold">{card.customer?.full_name || card.customer?.email || card.number}</p>
              <p className="text-3xl font-semibold tabular-nums">
                {type === "stamps" && card.program?.stamps_required
                  ? t("loyalty.card.progress", { count: card.balance, required: card.program.stamps_required })
                  : loyaltyAmount(t, type, card.balance)}
              </p>
            </CardContent>
          </Card>

          {done ? (
            <p
              className="flex items-center gap-2 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-200"
              role="status"
            >
              <CircleCheck className="size-4 shrink-0" /> {done}
            </p>
          ) : null}

          {card.status === "blocked" ? (
            <p className="bg-destructive/10 text-destructive rounded-xl px-4 py-3 text-sm">{t("loyalty.card.blockedBanner")}</p>
          ) : (
            <>
              <Card>
                <CardContent className="space-y-3 pt-6">
                  {type === "stamps" ? (
                    <>
                      <p className="text-sm font-medium">{t("loyalty.scan.addStamps")}</p>
                      <div className="grid grid-cols-3 gap-2">
                        {[1, 2, 3].map((n) => (
                          <Button key={n} size="lg" className="h-14 rounded-2xl text-lg" disabled={busy} onClick={() => void book(n)}>
                            +{n}
                          </Button>
                        ))}
                      </div>
                    </>
                  ) : (
                    <form method="post"
                      className="space-y-2"
                      onSubmit={(e) => {
                        e.preventDefault()
                        if (spend !== null && spend > 0) void book()
                      }}
                    >
                      <Label htmlFor="loyalty-bill">{t("loyalty.scan.bill")}</Label>
                      <MoneyInput id="loyalty-bill" value={bill} onChange={(e) => setBill(e.target.value)} />
                      {spend !== null && spend > 0 ? (
                        <p className="text-muted-foreground text-xs">{t("loyalty.scan.pointsPreview", { points: loyaltyAmount(t, type, points) })}</p>
                      ) : null}
                      <Button type="submit" size="lg" className="h-12 w-full rounded-2xl" disabled={busy || spend === null || spend <= 0}>
                        {earn.isPending ? <Loader2 className="animate-spin" /> : null}
                        {t("loyalty.scan.addPoints")}
                      </Button>
                    </form>
                  )}
                </CardContent>
              </Card>

              <Card>
                <CardContent className="space-y-2 pt-6">
                  <p className="text-sm font-medium">{t("loyalty.card.rewards")}</p>
                  {byNumber && card.available_rewards?.length ? <p className="text-muted-foreground text-sm">{t("loyalty.scan.rewardsNeedQr")}</p> : null}
                  {card.available_rewards?.length ? (
                    <ul className="divide-y rounded-xl border">
                      {card.available_rewards.map((r) => (
                        <li key={r.id} className="flex items-center gap-3 px-3 py-2.5">
                          <Gift className="text-muted-foreground size-4 shrink-0" aria-hidden />
                          <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium">{r.name}</p>
                            <p className="text-muted-foreground text-xs">{loyaltyAmount(t, type, r.cost)}</p>
                          </div>
                          <Button
                            size="sm"
                            disabled={!r.affordable || busy || byNumber}
                            onClick={async () => {
                              const ok = await confirm({
                                title: t("loyalty.scan.redeemTitle", { name: r.name }),
                                description: t("loyalty.scan.redeemBody", { cost: loyaltyAmount(t, type, r.cost) }),
                                confirmLabel: t("loyalty.scan.redeem"),
                              })
                              if (!ok) return
                              try {
                                const res = await redeem.mutateAsync({ code, rewardId: r.id, idempotencyKey: keyFor(`redeem:${r.id}`) })
                                pendingKey.current = null
                                setCard(res.card)
                                setDone(t("loyalty.scan.redeemedToast", { name: r.name }))
                              } catch (err) {
                                toast.error(errorMessage(err))
                              }
                            }}
                          >
                            {t("loyalty.scan.redeem")}
                          </Button>
                        </li>
                      ))}
                    </ul>
                  ) : (
                    <p className="text-muted-foreground text-sm">{t("loyalty.scan.noRewards")}</p>
                  )}
                </CardContent>
              </Card>
            </>
          )}

          <Button variant="outline" size="lg" className="h-12 w-full rounded-2xl" onClick={reset}>
            {t("loyalty.scan.next")}
          </Button>
        </div>
      )}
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
