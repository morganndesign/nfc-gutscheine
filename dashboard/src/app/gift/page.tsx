"use client"

import { useEffect, useState } from "react"
import { useRouter } from "next/navigation"
import { CircleCheck, Gift, Loader2, MailCheck, Wallet } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { JoinForm } from "@/components/loyalty/join-form"
import { ApiError, api, errorMessage } from "@/lib/api/client"
import type { PublicGift } from "@/lib/api/types"
import { formatDate } from "@/lib/format"
import { useI18n } from "@/lib/i18n"
import { formatMoney } from "@/lib/money"
import { LoyaltyFrame } from "../l/loyalty-frame"

/**
 * A gift link (decision 2026-12-20): `/gift#GCPV1.…`, from an e-mail, a message or the QR on a printed voucher. The
 * secret stays in the fragment and travels only in a request body. The recipient sees the gift and adds it to Wallet:
 * they join the restaurant's card, accepting its terms themselves. Until then the link pays at the till.
 */
export default function GiftPage() {
  const router = useRouter()
  const { t } = useI18n()
  const [token, setToken] = useState<string | null>(null)
  const [gift, setGift] = useState<PublicGift | null>(null)
  const [invalid, setInvalid] = useState(false)
  const [addedToCard, setAddedToCard] = useState(false)

  useEffect(() => {
    const value = decodeURIComponent(window.location.hash.replace(/^#/, ""))
    if (!value) {
      setInvalid(true)
      return
    }
    setToken(value)
    api<{ data: PublicGift }>("/gift", { method: "POST", body: { token: value } })
      .then((r) => setGift(r.data))
      .catch(() => setInvalid(true))
  }, [])

  const message = (icon: React.ReactNode, title: string, body: string) => (
    <LoyaltyFrame program={gift?.program ?? null}>
      <Card>
        <CardContent className="space-y-2 py-10 text-center">
          {icon}
          <h1 className="text-xl font-semibold">{title}</h1>
          <p className="text-muted-foreground text-sm">{body}</p>
        </CardContent>
      </Card>
    </LoyaltyFrame>
  )

  if (invalid) return message(<Gift className="text-muted-foreground mx-auto size-10" aria-hidden />, t("gift.page.invalidTitle"), t("gift.page.invalidBody"))
  if (!gift || !token) {
    return (
      <LoyaltyFrame program={null}>
        <Skeleton className="h-[32rem] w-full rounded-2xl" />
      </LoyaltyFrame>
    )
  }
  if (addedToCard)
    return message(<MailCheck className="text-muted-foreground mx-auto size-10" aria-hidden />, t("gift.page.addedToCardTitle"), t("gift.page.addedToCardBody"))
  if (gift.state === "added" || !gift.gift) {
    return message(<CircleCheck className="mx-auto size-10 text-emerald-600" aria-hidden />, t("gift.page.addedTitle"), t("gift.page.addedBody"))
  }

  const g = gift.gift
  const color = gift.program?.color ?? "#1F2937"
  return (
    <LoyaltyFrame program={gift.program}>
      <Card className="overflow-hidden">
        <div className="space-y-2 px-6 pt-6 pb-4 text-center" style={{ borderTop: `6px solid ${color}` }}>
          <Gift className="mx-auto size-9" style={{ color }} aria-hidden />
          <p className="text-muted-foreground text-sm">
            {g.recipient_name
              ? t("gift.page.for", { name: g.recipient_name, restaurant: gift.restaurant.name })
              : t("gift.page.forYou", { restaurant: gift.restaurant.name })}
          </p>
          <p className="text-4xl font-semibold tracking-tight tabular-nums">{formatMoney(g.balance, g.currency)}</p>
          {g.gift_message ? <p className="text-sm whitespace-pre-line italic">„{g.gift_message}“</p> : null}
          <p className="text-muted-foreground text-xs">
            {g.expires_at ? t("gift.page.validUntil", { date: formatDate(g.expires_at) }) : t("gift.page.noExpiry")}
          </p>
        </div>
        <CardContent className="space-y-4 border-t pt-5">
          {gift.program ? (
            <>
              <ExistingCard restaurant={gift.restaurant.name} token={token} onAdded={() => setAddedToCard(true)} />
              <div className="space-y-1">
                <h1 className="text-lg font-semibold">{t("gift.page.addTitle")}</h1>
                <p className="text-muted-foreground text-sm">{t("gift.page.addBody", { restaurant: gift.restaurant.name })}</p>
              </div>
              <JoinForm
                program={gift.program}
                submitLabel={t("gift.page.addSubmit")}
                icon={<Wallet />}
                onSubmit={async (body) => {
                  const r = await api<{ data: { status: "created"; token: string } | { status: "added" } }>("/gift/claim", {
                    method: "POST",
                    body: { ...body, token },
                  })
                  if (r.data.status === "created") router.replace(`/l/card#t=${encodeURIComponent(r.data.token)}`)
                  else setAddedToCard(true)
                }}
              />
            </>
          ) : (
            <p className="text-sm">{t("gift.page.showAtTill")}</p>
          )}
          <p className="text-muted-foreground text-xs">{t("gift.page.keepSafe")}</p>
        </CardContent>
      </Card>
    </LoyaltyFrame>
  )
}

/**
 * "I already have a card" (live test 2026-12-21): the guest types only the e-mail of their card and the gift goes
 * onto it; no second sign-up. An address without a card is told to fill in the form below.
 */
function ExistingCard({ restaurant, token, onAdded }: { restaurant: string; token: string; onAdded: () => void }) {
  const { t } = useI18n()
  const [email, setEmail] = useState("")
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  return (
    <form method="post"
      className="bg-muted/50 space-y-2 rounded-xl p-4"
      onSubmit={async (e) => {
        e.preventDefault()
        setBusy(true)
        setError(null)
        try {
          await api("/gift/claim", { method: "POST", body: { token, existing: true, email: email.trim() } })
          onAdded()
        } catch (err) {
          setError(err instanceof ApiError && err.status === 429 ? t("loyalty.join.tooMany") : errorMessage(err, t("loyalty.join.error")))
        } finally {
          setBusy(false)
        }
      }}
    >
      <p className="font-medium">{t("gift.page.existingTitle", { restaurant })}</p>
      <p className="text-muted-foreground text-sm">{t("gift.page.existingBody")}</p>
      <Label htmlFor="existing-email" className="sr-only">
        {t("gift.page.existingEmail")}
      </Label>
      <div className="flex gap-2">
        <Input
          id="existing-email"
          type="email"
          required
          autoComplete="email"
          placeholder={t("gift.page.existingEmail")}
          value={email}
          onChange={(e) => setEmail(e.target.value)}
        />
        <Button type="submit" disabled={busy || !email.trim()}>
          {busy ? <Loader2 className="animate-spin" aria-hidden /> : <Wallet aria-hidden />}
          {t("gift.page.existingSubmit")}
        </Button>
      </div>
      {error ? (
        <p role="alert" className="text-destructive text-sm">
          {error}
        </p>
      ) : null}
    </form>
  )
}
