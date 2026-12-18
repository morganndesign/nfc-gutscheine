"use client"

import { useRef, useState } from "react"
import { CircleCheck, Gift, Loader2, QrCode, Wallet } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { MoneyInput } from "@/components/common/money-input"
import { loyaltyAmount, pointsFor } from "@/components/loyalty/units"
import { PaymentFields, paymentComplete } from "@/components/vouchers/payment-fields"
import { QrScanner } from "@/components/waiter/qr-scanner"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { Label } from "@/components/ui/label"
import { errorMessage, newIdempotencyKey } from "@/lib/api/client"
import type { PaymentInput } from "@/lib/api/hooks"
import { useEarn, useOneCardAddVoucher, useOneCardPay, useOneCardTopUp, useRedeemReward } from "@/lib/api/loyalty"
import type { LoyaltyCard, OneCardView } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"
import { formatMoney, parseMoneyInput } from "@/lib/money"

/**
 * The till with one card for everything (trial, decision 2026-12-18): after one scan, staff see the guest's money and
 * every program, and book stamps, points, rewards, a payment or a top-up on the same screen. Each booking keeps its
 * idempotency key until it succeeds, so a retry after a network error never books twice.
 */
export function OneCardTill({ code, view, onView }: { code: string; view: OneCardView; onView: (view: OneCardView) => void }) {
  const t = useT()
  const confirm = useConfirm()
  const { can } = useAuth()
  const earn = useEarn()
  const redeem = useRedeemReward()
  const pay = useOneCardPay()
  const topUp = useOneCardTopUp()
  const addVoucher = useOneCardAddVoucher()
  const [done, setDone] = useState<string | null>(null)
  const [bills, setBills] = useState<Record<string, string>>({})
  const [payInput, setPayInput] = useState("")
  const [topUpInput, setTopUpInput] = useState("")
  const [payment, setPayment] = useState<PaymentInput>({ method: "cash" })
  const [voucherCamera, setVoucherCamera] = useState(false)
  const pendingKey = useRef<{ action: string; key: string } | null>(null)

  const keyFor = (action: string) => {
    if (pendingKey.current?.action !== action) pendingKey.current = { action, key: newIdempotencyKey() }
    return pendingKey.current.key
  }
  // A typed card number finds the card and gives stamps or points; money and rewards need the scanned QR.
  const byNumber = /^\d{8}$/.test(code.replace(/\s+/g, ""))
  const money = view.money
  const currency = money?.currency ?? "EUR"
  const guest = view.cards[0]?.customer
  const busy = earn.isPending || redeem.isPending || pay.isPending || topUp.isPending || addVoucher.isPending
  const payCents = parseMoneyInput(payInput)
  const topUpCents = parseMoneyInput(topUpInput)

  const after = (next: OneCardView | null | undefined, message: string) => {
    pendingKey.current = null
    if (next) onView(next)
    setDone(message)
  }

  const book = async (card: LoyaltyCard, count?: number) => {
    const spend = count === undefined ? parseMoneyInput(bills[card.id] ?? "") : null
    if (count === undefined && (!spend || spend <= 0)) return
    const type = card.program?.type
    try {
      const r = await earn.mutateAsync({
        code,
        count,
        spend: spend ?? undefined,
        programId: card.program?.id,
        idempotencyKey: keyFor(`earn:${card.id}:${count ?? `s${spend}`}`),
      })
      setBills((b) => ({ ...b, [card.id]: "" }))
      after(
        r.one_card,
        `${card.program?.name}: ${t("loyalty.scan.earned", { amount: loyaltyAmount(t, type, r.data.amount), balance: loyaltyAmount(t, type, r.card.balance) })}`,
      )
    } catch (err) {
      toast.error(errorMessage(err))
    }
  }

  return (
    <div className="space-y-4">
      <Card className="overflow-hidden">
        <CardContent className="space-y-1 pt-5">
          <div className="flex items-center justify-between gap-2">
            <p className="text-lg font-semibold">{guest?.full_name || guest?.email || view.cards[0]?.number}</p>
            <Badge variant="secondary">{t("onecard.scan.badge")}</Badge>
          </div>
          {money ? (
            <p className="text-3xl font-semibold tabular-nums">
              <span className="text-muted-foreground mr-2 text-sm font-normal">{t("onecard.scan.money")}</span>
              {formatMoney(money.balance, currency)}
            </p>
          ) : null}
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

      {money ? (
        <Card>
          <CardContent className="space-y-4 pt-6">
            {byNumber ? <p className="text-muted-foreground text-sm">{t("onecard.scan.needQr")}</p> : null}

            {can("vouchers.redeem") ? (
              <form method="post"
                className="space-y-2"
                onSubmit={async (e) => {
                  e.preventDefault()
                  if (!payCents || payCents <= 0) return
                  const ok = await confirm({
                    title: t("onecard.scan.payConfirm", { amount: formatMoney(payCents, currency) }),
                    confirmLabel: t("onecard.scan.pay"),
                  })
                  if (!ok) return
                  try {
                    const r = await pay.mutateAsync({ code, amount: payCents, idempotencyKey: keyFor(`pay:${payCents}`) })
                    setPayInput("")
                    after(
                      r.one_card,
                      t("onecard.scan.paid", { amount: formatMoney(r.data.paid, currency), balance: formatMoney(r.one_card?.money?.balance ?? 0, currency) }),
                    )
                  } catch (err) {
                    toast.error(errorMessage(err))
                  }
                }}
              >
                <Label htmlFor="one-card-pay" className="flex items-center gap-2">
                  <Wallet className="size-4" /> {t("onecard.scan.pay")}
                </Label>
                <MoneyInput id="one-card-pay" value={payInput} disabled={byNumber} onChange={(e) => setPayInput(e.target.value)} />
                {money.balance > 0 ? (
                  <Button
                    type="button"
                    variant="link"
                    size="sm"
                    className="h-auto px-0"
                    disabled={byNumber}
                    onClick={() => setPayInput((money.balance / 100).toFixed(2).replace(".", ","))}
                  >
                    {t("onecard.scan.payAll", { amount: formatMoney(money.balance, currency) })}
                  </Button>
                ) : (
                  <p className="text-muted-foreground text-xs">{t("onecard.scan.noMoney")}</p>
                )}
                <Button
                  type="submit"
                  size="lg"
                  className="h-12 w-full rounded-2xl"
                  disabled={byNumber || busy || !payCents || payCents <= 0 || payCents > money.balance}
                >
                  {pay.isPending ? <Loader2 className="animate-spin" /> : null}
                  {payCents ? t("onecard.scan.paySubmit", { amount: formatMoney(payCents, currency) }) : t("onecard.scan.pay")}
                </Button>
              </form>
            ) : null}

            {can("vouchers.reload") ? (
              <form method="post"
                className="space-y-3 border-t pt-4"
                onSubmit={async (e) => {
                  e.preventDefault()
                  if (!topUpCents || topUpCents <= 0 || !paymentComplete(payment)) return
                  try {
                    const r = await topUp.mutateAsync({ code, amount: topUpCents, payment, idempotencyKey: keyFor(`topup:${topUpCents}:${payment.method}`) })
                    setTopUpInput("")
                    setPayment({ method: "cash" })
                    after(
                      r.one_card,
                      t("onecard.scan.toppedUp", {
                        amount: formatMoney(topUpCents, currency),
                        balance: formatMoney(r.one_card?.money?.balance ?? 0, currency),
                      }),
                    )
                  } catch (err) {
                    toast.error(errorMessage(err))
                  }
                }}
              >
                <Label htmlFor="one-card-topup">{t("onecard.scan.topUp")}</Label>
                <MoneyInput id="one-card-topup" value={topUpInput} disabled={byNumber} onChange={(e) => setTopUpInput(e.target.value)} />
                <PaymentFields value={payment} onChange={setPayment} />
                <Button
                  type="submit"
                  variant="outline"
                  size="lg"
                  className="h-12 w-full rounded-2xl"
                  disabled={byNumber || busy || !topUpCents || topUpCents <= 0 || !paymentComplete(payment)}
                >
                  {topUp.isPending ? <Loader2 className="animate-spin" /> : null}
                  {topUpCents ? t("onecard.scan.topUpSubmit", { amount: formatMoney(topUpCents, currency) }) : t("onecard.scan.topUp")}
                </Button>
              </form>
            ) : null}

            {can("vouchers.redeem") ? (
              <div className="space-y-2 border-t pt-4">
                <p className="text-sm font-medium">{t("onecard.scan.addVoucher")}</p>
                <p className="text-muted-foreground text-xs">{t("onecard.scan.addVoucherText")}</p>
                {voucherCamera ? (
                  <div className="space-y-2">
                    <QrScanner
                      onResult={async (value) => {
                        setVoucherCamera(false)
                        try {
                          const r = await addVoucher.mutateAsync({ code, voucherCode: value })
                          after(r.one_card, t("onecard.scan.voucherAdded", { number: r.data.voucher_number, amount: formatMoney(r.data.balance, currency) }))
                        } catch (err) {
                          toast.error(errorMessage(err))
                        }
                      }}
                      onError={(message) => {
                        setVoucherCamera(false)
                        toast.error(message)
                      }}
                    />
                    <Button variant="outline" className="w-full" onClick={() => setVoucherCamera(false)}>
                      {t("common.cancel")}
                    </Button>
                  </div>
                ) : (
                  <Button variant="outline" className="w-full" disabled={byNumber || busy} onClick={() => setVoucherCamera(true)}>
                    {addVoucher.isPending ? <Loader2 className="animate-spin" /> : <QrCode />} {t("onecard.scan.scanVoucher")}
                  </Button>
                )}
              </div>
            ) : null}
          </CardContent>
        </Card>
      ) : null}

      <h2 className="pt-2 text-base font-semibold">{t("onecard.scan.programs")}</h2>
      {view.cards.map((card) => {
        const type = card.program?.type
        const spend = parseMoneyInput(bills[card.id] ?? "")
        const points = spend !== null && card.program?.points_per_unit ? pointsFor(spend, card.program.points_per_unit) : 0
        return (
          <Card key={card.id} className="overflow-hidden">
            <div className="h-2" style={{ background: card.program?.color }} />
            <CardContent className="space-y-3 pt-4">
              <div className="flex items-baseline justify-between gap-2">
                <p className="font-medium">{card.program?.name}</p>
                <p className="text-xl font-semibold tabular-nums">
                  {type === "stamps" && card.program?.stamps_required
                    ? t("loyalty.card.progress", { count: card.balance, required: card.program.stamps_required })
                    : loyaltyAmount(t, type, card.balance)}
                </p>
              </div>
              {card.status === "blocked" ? (
                <p className="bg-destructive/10 text-destructive rounded-xl px-4 py-3 text-sm">{t("loyalty.card.blockedBanner")}</p>
              ) : type === "stamps" ? (
                <div className="grid grid-cols-3 gap-2">
                  {[1, 2, 3].map((n) => (
                    <Button key={n} size="lg" className="h-12 rounded-2xl text-lg" disabled={busy} onClick={() => void book(card, n)}>
                      +{n}
                    </Button>
                  ))}
                </div>
              ) : (
                <form method="post"
                  className="space-y-2"
                  onSubmit={(e) => {
                    e.preventDefault()
                    void book(card)
                  }}
                >
                  <Label htmlFor={`bill-${card.id}`}>{t("loyalty.scan.bill")}</Label>
                  <MoneyInput id={`bill-${card.id}`} value={bills[card.id] ?? ""} onChange={(e) => setBills((b) => ({ ...b, [card.id]: e.target.value }))} />
                  {spend !== null && spend > 0 ? (
                    <p className="text-muted-foreground text-xs">{t("loyalty.scan.pointsPreview", { points: loyaltyAmount(t, type, points) })}</p>
                  ) : null}
                  <Button type="submit" className="w-full rounded-2xl" disabled={busy || spend === null || spend <= 0}>
                    {t("loyalty.scan.addPoints")}
                  </Button>
                </form>
              )}
              {card.status !== "blocked" && card.available_rewards?.length ? (
                <ul className="divide-y rounded-xl border">
                  {card.available_rewards.map((r) => (
                    <li key={r.id} className="flex items-center gap-3 px-3 py-2">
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
                            const res = await redeem.mutateAsync({
                              code,
                              rewardId: r.id,
                              programId: card.program?.id,
                              idempotencyKey: keyFor(`redeem:${r.id}`),
                            })
                            after(res.one_card, t("loyalty.scan.redeemedToast", { name: r.name }))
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
              ) : null}
            </CardContent>
          </Card>
        )
      })}
    </div>
  )
}
