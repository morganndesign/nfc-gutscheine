"use client"

import { useEffect, useState } from "react"
import { ExternalLink, Gift, Link2Off, Loader2, Megaphone, Star, UtensilsCrossed, Wallet } from "lucide-react"
import { Card, CardContent } from "@/components/ui/card"
import { Skeleton } from "@/components/ui/skeleton"
import { loyaltyAmount } from "@/components/loyalty/units"
import { api } from "@/lib/api/client"
import type { PublicLoyaltyCard } from "@/lib/api/types"
import { useI18n } from "@/lib/i18n"
import { formatMoney } from "@/lib/money"
import { svgDataUrl } from "@/lib/svg"
import { LoyaltyFrame } from "../loyalty-frame"

/**
 * The guest's card (from the link in their e-mail): the QR staff scan, the balance and the rewards. The link's token
 * sits in the URL fragment (`#t=…`), which browsers never send to a server or put in a referrer; the page posts it.
 */
export default function GuestCardPage() {
  const { t } = useI18n()
  const [view, setView] = useState<PublicLoyaltyCard | null>(null)
  const [invalid, setInvalid] = useState(false)
  const [token, setToken] = useState<string | null>(null)
  const [device, setDevice] = useState<"ios" | "android" | "other">("other")

  useEffect(() => {
    // Apple Wallet is offered except on Android, Google Wallet except on iPhone and iPad; a computer shows both.
    const ua = navigator.userAgent
    setDevice(/Android/i.test(ua) ? "android" : /iPhone|iPad|iPod/i.test(ua) ? "ios" : "other")
    const fromLink = new URLSearchParams(window.location.hash.slice(1)).get("t")
    if (!fromLink) {
      setInvalid(true)
      return
    }
    setToken(fromLink)
    api<{ data: PublicLoyaltyCard }>("/loyalty-card", { method: "POST", body: { token: fromLink } })
      .then((r) => setView(r.data))
      .catch(() => setInvalid(true))
  }, [])

  if (invalid) {
    return (
      <LoyaltyFrame program={null}>
        <Card>
          <CardContent className="space-y-2 py-10 text-center">
            <Link2Off className="text-muted-foreground mx-auto size-10" aria-hidden />
            <h1 className="text-xl font-semibold">{t("loyalty.guestCard.invalidTitle")}</h1>
            <p className="text-muted-foreground text-sm">{t("loyalty.guestCard.invalidBody")}</p>
          </CardContent>
        </Card>
      </LoyaltyFrame>
    )
  }
  if (!view) {
    return (
      <LoyaltyFrame program={null}>
        <Skeleton className="h-[32rem] w-full rounded-2xl" />
      </LoyaltyFrame>
    )
  }

  const { program, card } = view
  const required = program.stamps_required ?? 0
  const blocked = card.status === "blocked"

  return (
    <LoyaltyFrame program={program}>
      <div className="space-y-4">
        <Card className="overflow-hidden !pt-0">
          <div className="px-6 py-5 text-white" style={{ background: program.color }}>
            <p className="text-sm opacity-80">{program.name}</p>
            <p className="mt-1 text-xl font-semibold">{card.first_name ? t("loyalty.guestCard.hello", { name: card.first_name }) : program.restaurant.name}</p>
            <p className="mt-3 text-4xl font-semibold tabular-nums">
              {program.type === "stamps" && required > 0
                ? t("loyalty.card.progress", { count: card.balance, required })
                : loyaltyAmount(t, program.type, card.balance)}
            </p>
            {program.type === "stamps" && required > 0 ? (
              <div className="mt-3 flex flex-wrap gap-x-1.5 gap-y-2" aria-hidden>
                {Array.from({ length: required }).map((_, i) => {
                  const date = i < card.balance ? shortDate(card.stamp_dates?.[i]) : null
                  return (
                    <span key={i} className="flex w-8 flex-col items-center gap-0.5">
                      <span
                        className={i < card.balance ? "size-5 rounded-full border-2 border-white bg-white" : "size-5 rounded-full border-2 border-white/60"}
                      />
                      {card.stamp_dates?.length ? <span className="h-3 text-[10px] leading-3 tabular-nums opacity-90">{date}</span> : null}
                    </span>
                  )
                })}
              </div>
            ) : null}
            <p className="mt-3 text-xs opacity-80">{t("loyalty.guestCard.visits", { count: card.visits })}</p>
          </div>
          <CardContent className="flex flex-col items-center gap-3 pt-6">
            {blocked ? (
              <p className="bg-destructive/10 text-red-ink w-full rounded-lg px-3 py-2 text-center text-sm">{t("loyalty.guestCard.blocked")}</p>
            ) : (
              <>
                {/* eslint-disable-next-line @next/next/no-img-element -- generated QR */}
                <img src={svgDataUrl(card.qr_svg)} alt={t("loyalty.guestCard.show")} className="size-64 rounded-xl bg-white p-2" />
                <p className="text-muted-foreground text-center text-sm">{t("loyalty.guestCard.show")}</p>
              </>
            )}
            {!blocked && token ? (
              <>
                {view.wallet.apple && device !== "android" ? (
                  <WalletButton label={t("loyalty.guestCard.addToAppleWallet")} path="/loyalty-card/apple-wallet" token={token} />
                ) : null}
                {view.wallet.google && device !== "ios" ? (
                  <WalletButton label={t("loyalty.guestCard.addToGoogleWallet")} path="/loyalty-card/google-wallet" token={token} />
                ) : null}
              </>
            ) : null}
            <p className="text-muted-foreground text-xs">
              {t("loyalty.guestCard.number")}: <span className="font-mono">{card.number}</span>
            </p>
          </CardContent>
        </Card>

        {view.one_card ? (
          <Card>
            <CardContent className="space-y-3 pt-6">
              {view.one_card.money ? (
                <div className="flex items-baseline justify-between gap-3">
                  <p className="text-sm font-medium">{t("onecard.card.money")}</p>
                  <p className="text-2xl font-semibold tabular-nums">{formatMoney(view.one_card.money.balance, view.one_card.money.currency)}</p>
                </div>
              ) : null}
              {view.one_card.programs.length ? (
                <div className="space-y-1.5">
                  <p className="text-sm font-medium">{t("onecard.card.programs")}</p>
                  <ul className="space-y-1.5">
                    {view.one_card.programs.map((p, i) => (
                      <li key={i} className="flex items-center justify-between gap-3 text-sm">
                        <span className="flex min-w-0 items-center gap-2">
                          <span aria-hidden className="size-2.5 shrink-0 rounded-full" style={{ background: p.color }} />
                          <span className="truncate">{p.name}</span>
                        </span>
                        <span className="tabular-nums">
                          {p.type === "stamps" && p.stamps_required
                            ? t("loyalty.card.progress", { count: p.balance, required: p.stamps_required })
                            : loyaltyAmount(t, p.type, p.balance)}
                        </span>
                      </li>
                    ))}
                  </ul>
                </div>
              ) : null}
              <p className="text-muted-foreground text-xs">{t("onecard.card.how")}</p>
            </CardContent>
          </Card>
        ) : null}

        {card.message ? (
          <Card>
            <CardContent className="flex gap-3 pt-6">
              <Megaphone className="mt-0.5 size-5 shrink-0" style={{ color: program.color }} aria-hidden />
              <div className="min-w-0 space-y-1">
                <p className="text-sm font-medium">{t("loyalty.guestCard.news")}</p>
                <p className="text-sm whitespace-pre-line">{card.message}</p>
              </div>
            </CardContent>
          </Card>
        ) : null}

        {program.links?.length ? (
          <div className="grid gap-2">
            {program.links.map((l) => {
              const Icon = l.kind === "menu" ? UtensilsCrossed : l.kind === "review" ? Star : ExternalLink
              return (
                <a
                  key={l.kind}
                  href={l.url}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="bg-card flex h-12 items-center gap-3 rounded-xl border px-4 text-sm font-medium shadow-sm"
                >
                  <Icon className="size-5 shrink-0" style={{ color: program.color }} aria-hidden />
                  {t(`wallet.links.${l.kind}Link`)}
                </a>
              )
            })}
          </div>
        ) : null}

        {program.rewards.length ? (
          <Card>
            <CardContent className="space-y-2 pt-6">
              <p className="text-sm font-medium">{t("loyalty.guestCard.rewardsTitle")}</p>
              <ul className="space-y-1.5">
                {program.rewards.map((r, i) => (
                  <li key={i} className="flex items-center gap-2 text-sm">
                    <Gift className="size-4 shrink-0" style={{ color: program.color }} aria-hidden />
                    <span className="flex-1">{r.name}</span>
                    <span className={card.balance >= r.cost ? "text-xs font-medium" : "text-muted-foreground text-xs"}>
                      {card.balance >= r.cost ? t("loyalty.card.ready") : loyaltyAmount(t, program.type, r.cost)}
                    </span>
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        ) : null}

        <p className="text-muted-foreground px-2 text-center text-xs">{t("loyalty.guestCard.save")}</p>
      </div>
    </LoyaltyFrame>
  )
}

/** "Add to … Wallet": asks the server for the pass link (the card link's token in the body), then opens it. */
function WalletButton({ label, path, token }: { label: string; path: string; token: string }) {
  const [adding, setAdding] = useState(false)

  return (
    <button
      type="button"
      disabled={adding}
      onClick={async () => {
        setAdding(true)
        try {
          const r = await api<{ data: { url: string } }>(path, { method: "POST", body: { token } })
          window.location.assign(r.data.url)
        } finally {
          setTimeout(() => setAdding(false), 3000)
        }
      }}
      className="flex h-12 w-full max-w-xs items-center justify-center gap-2 rounded-xl bg-black px-4 text-sm font-medium text-white disabled:opacity-60"
    >
      {adding ? <Loader2 className="size-4 animate-spin" aria-hidden /> : <Wallet className="size-4" aria-hidden />}
      {label}
    </button>
  )
}

/** "2026-12-20" → "20.12." (the date under a stamp). */
function shortDate(day: string | undefined): string | null {
  const m = day ? /^\d{4}-(\d{2})-(\d{2})$/.exec(day) : null
  return m ? `${Number(m[2])}.${Number(m[1])}.` : null
}
