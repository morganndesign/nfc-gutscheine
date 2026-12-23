"use client"

import { useRef, useState } from "react"
import { CircleCheck, Loader2, QrCode, Wallet } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { MoneyInput } from "@/components/common/money-input"
import { Segmented } from "@/components/common/segmented"
import { Avatar } from "@/components/design/avatar"
import { Panel } from "@/components/design/panel"
import { CardBooking } from "@/components/loyalty/card-booking"
import { loyaltyAmount } from "@/components/loyalty/units"
import { PaymentFields, paymentComplete } from "@/components/vouchers/payment-fields"
import { QrScanner } from "@/components/waiter/qr-scanner"
import { Button } from "@/components/ui/button"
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
export function OneCardTill({
  code,
  view,
  onView,
  onNext,
}: {
  code: string
  view: OneCardView
  onView: (view: OneCardView) => void
  /** On to the next guest. */
  onNext: () => void
}) {
  const t = useT()
  const confirm = useConfirm()
  const { can } = useAuth()
  const earn = useEarn()
  const redeem = useRedeemReward()
  const pay = useOneCardPay()
  const topUp = useOneCardTopUp()
  const addVoucher = useOneCardAddVoucher()
  const [done, setDone] = useState<string | null>(null)
  const [picked, setPicked] = useState(view.cards[0]?.id ?? "")
  const [fresh, setFresh] = useState(0)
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

  const after = (next: OneCardView | null | undefined, message: string, stamps = 0) => {
    pendingKey.current = null
    setFresh(stamps)
    if (next) onView(next)
    setDone(message)
  }

  const card = view.cards.find((c) => c.id === picked) ?? view.cards[0]
  const required = card?.program?.type === "stamps" ? (card.program.stamps_required ?? 0) : 0
  const name = guest?.full_name || guest?.email || view.cards[0]?.number || ""

  const book = async (target: LoyaltyCard, booking: { count: number } | { spend: number }): Promise<boolean> => {
    const type = target.program?.type
    try {
      const r = await earn.mutateAsync({
        code,
        ...booking,
        programId: target.program?.id,
        idempotencyKey: keyFor(`earn:${target.id}:${"count" in booking ? booking.count : `s${booking.spend}`}`),
      })
      after(
        r.one_card,
        `${target.program?.name}: ${t("loyalty.scan.earned", { amount: loyaltyAmount(t, type, r.data.amount), balance: loyaltyAmount(t, type, r.card.balance) })}`,
        type === "stamps" ? r.data.amount : 0,
      )
      return true
    } catch (err) {
      toast.error(errorMessage(err))
      return false
    }
  }

  return (
    <div className="space-y-4">
      <Panel order={1} className="gap-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="flex min-w-0 items-center gap-4">
            <Avatar name={name} seed={guest?.id} />
            <div className="min-w-0">
              <h2 className="truncate font-semibold">{name}</h2>
              <p className="text-muted-foreground text-xs">
                {t("onecard.scan.badge")}, <span className="tabular">{t("insights.till.card", { number: view.cards[0]?.number ?? "" })}</span>
              </p>
            </div>
          </div>
          <Button variant="outline" onClick={onNext}>
            {t("loyalty.scan.next")}
          </Button>
        </div>
        {money ? (
          <p className="flex items-baseline justify-between gap-4 border-t pt-4">
            <span className="text-muted-foreground">{t("onecard.scan.money")}</span>
            <span className="tabular text-2xl font-semibold tracking-[-0.025em]">{formatMoney(money.balance, currency)}</span>
          </p>
        ) : null}
        {done ? (
          <p className="text-grn-ink flex items-center gap-2 rounded-2xl bg-[color-mix(in_srgb,var(--grn)_12%,var(--card))] px-4 py-3" role="status">
            <CircleCheck className="size-5 shrink-0" /> {done}
          </p>
        ) : null}
        {view.cards.length > 1 && card ? (
          <Segmented
            value={card.id}
            onChange={(id) => {
              setPicked(id)
              setFresh(0)
            }}
            label={t("onecard.scan.programs")}
            options={view.cards.map((c) => ({
              value: c.id,
              label: `${c.program?.name ?? c.number} ${c.program?.type === "stamps" && c.program.stamps_required ? `${c.balance}/${c.program.stamps_required}` : c.balance}`,
            }))}
          />
        ) : null}
        {card ? (
          <CardBooking
            key={card.id}
            card={card}
            busy={busy}
            byNumber={byNumber}
            fresh={fresh}
            celebrate={fresh > 0 && required > 0 && card.balance >= required && card.balance - fresh < required}
            onStamps={(count) => void book(card, { count })}
            onPoints={(spend) => book(card, { spend })}
            onReward={async (r) => {
              try {
                const res = await redeem.mutateAsync({ code, rewardId: r.id, programId: card.program?.id, idempotencyKey: keyFor(`redeem:${r.id}`) })
                after(res.one_card, t("loyalty.scan.redeemedToast", { name: r.name }))
              } catch (err) {
                toast.error(errorMessage(err))
              }
            }}
          />
        ) : null}
      </Panel>

      {money ? (
        <Panel order={2} title={t("insights.till.money")}>
          <div className="mt-4 space-y-6">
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
                <Button type="submit" className="w-full" disabled={byNumber || busy || !payCents || payCents <= 0 || payCents > money.balance}>
                  {pay.isPending ? <Loader2 className="animate-spin" /> : null}
                  {payCents ? t("onecard.scan.paySubmit", { amount: formatMoney(payCents, currency) }) : t("onecard.scan.pay")}
                </Button>
              </form>
            ) : null}

            {can("vouchers.reload") ? (
              <form method="post"
                className="space-y-3 border-t pt-6"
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
                <MoneyInput id="one-card-topup" value={topUpInput} onChange={(e) => setTopUpInput(e.target.value)} />
                <PaymentFields value={payment} onChange={setPayment} />
                <Button type="submit" variant="outline" className="w-full" disabled={busy || !topUpCents || topUpCents <= 0 || !paymentComplete(payment)}>
                  {topUp.isPending ? <Loader2 className="animate-spin" /> : null}
                  {topUpCents ? t("onecard.scan.topUpSubmit", { amount: formatMoney(topUpCents, currency) }) : t("onecard.scan.topUp")}
                </Button>
              </form>
            ) : null}

            {can("vouchers.redeem") ? (
              <div className="space-y-2 border-t pt-6">
                <p className="font-medium">{t("onecard.scan.addVoucher")}</p>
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
          </div>
        </Panel>
      ) : null}
    </div>
  )
}
