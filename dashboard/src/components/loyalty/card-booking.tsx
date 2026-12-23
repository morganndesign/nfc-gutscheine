"use client"

import { useState } from "react"
import { Gift, Loader2 } from "lucide-react"
import { useConfirm } from "@/components/common/confirm"
import { MoneyInput } from "@/components/common/money-input"
import { IconChip } from "@/components/design/tag"
import { tilt } from "@/components/design/tilt"
import { loyaltyAmount, pointsFor } from "@/components/loyalty/units"
import { autoText, passColors, useProgramLook, WalletPass, type PassLook } from "@/components/loyalty/wallet-pass"
import { Button } from "@/components/ui/button"
import { Label } from "@/components/ui/label"
import { useLoyaltyPrograms } from "@/lib/api/loyalty"
import type { LoyaltyCard, LoyaltyProgram, LoyaltyReward } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { parseMoneyInput } from "@/lib/money"
import { useT } from "@/lib/i18n"

type PassProps = { card: LoyaltyCard; fresh?: number; celebrate?: boolean }

/** The guest's card as it is on their phone, with its own balance. */
export function GuestPass(props: PassProps) {
  const { can } = useAuth()
  // Waiters may stamp but not open the programs: for them the pass shows in its colour, without the pictures.
  return can("loyalty.view") ? <DesignedPass {...props} /> : <PlainPass {...props} />
}

function DesignedPass(props: PassProps) {
  const programs = useLoyaltyPrograms()
  const program = programs.data?.find((p) => p.id === props.card.program?.id)
  return program ? <ProgramPass {...props} program={program} /> : <PlainPass {...props} />
}

function ProgramPass({ program, ...props }: PassProps & { program: LoyaltyProgram }) {
  return <Pass {...props} look={useProgramLook(program)} />
}

function PlainPass(props: PassProps) {
  const color = props.card.program?.color ?? "#1F2937"
  const text = autoText(color)
  return <Pass {...props} look={{ color, text, stamp: text, showName: true, logoScale: 100, stripPosition: 50 }} />
}

function Pass({ card, fresh, celebrate, look }: PassProps & { look: PassLook }) {
  const t = useT()
  const type = card.program?.type ?? "stamps"
  const rewards = card.available_rewards ?? []
  const next = rewards.find((r) => !r.affordable) ?? rewards.at(-1)
  const missing = next ? Math.max(0, next.cost - card.balance) : 0
  return (
    <div className="gx-stage" style={passColors(look)}>
      <div className="gx-flip mx-auto w-full max-w-[440px]" {...tilt}>
        <div>
          <WalletPass
            look={look}
            type={type}
            balance={card.balance}
            required={card.program?.stamps_required ?? null}
            fresh={fresh}
            celebrate={celebrate}
            fields={[
              { label: t("wallet.design.member"), value: card.customer?.full_name || card.customer?.email || "–" },
              next
                ? {
                    label: missing > 0 ? t("wallet.design.nextReward", { count: loyaltyAmount(t, type, missing) }) : t("insights.pass.ready"),
                    value: next.name,
                  }
                : { label: t("loyalty.card.visits"), value: card.visits },
              { label: t("wallet.design.number"), value: card.number },
              { label: t("insights.pass.program"), value: card.program?.name ?? "–" },
            ]}
          />
        </div>
      </div>
    </div>
  )
}

/** Stamps, points and rewards for one card, below the picture of it. */
export function CardBooking({
  card,
  busy,
  byNumber,
  fresh,
  celebrate,
  onStamps,
  onPoints,
  onReward,
}: {
  card: LoyaltyCard
  busy: boolean
  /** Found by its typed number: stamps and points are fine, rewards need the scanned QR (decision 2026-12-17). */
  byNumber: boolean
  fresh?: number
  celebrate?: boolean
  onStamps: (count: number) => void
  /** Resolves to true once booked: the amount is cleared then. */
  onPoints: (spend: number) => Promise<boolean>
  onReward: (reward: LoyaltyReward) => void
}) {
  const t = useT()
  const confirm = useConfirm()
  const [bill, setBill] = useState("")
  const type = card.program?.type
  const spend = parseMoneyInput(bill)
  const points = spend !== null && card.program?.points_per_unit ? pointsFor(spend, card.program.points_per_unit) : 0

  return (
    <div className="space-y-6">
      <GuestPass card={card} fresh={fresh} celebrate={celebrate} />
      {card.status === "blocked" ? (
        <p className="bg-destructive/10 text-red-ink rounded-2xl px-4 py-3 text-sm">{t("loyalty.card.blockedBanner")}</p>
      ) : (
        <>
          {type === "stamps" ? (
            <div role="group" aria-label={t("loyalty.scan.addStamps")}>
              <div className="grid grid-cols-3 gap-2">
                {[1, 2, 3].map((n) => (
                  <Button key={n} variant={n === 1 ? "default" : "outline"} className="min-h-16" disabled={busy} onClick={() => onStamps(n)}>
                    +{n}
                  </Button>
                ))}
              </div>
              <p className="text-muted-foreground mt-2 text-center text-xs">{t("loyalty.scan.addStamps")}</p>
            </div>
          ) : (
            <form method="post"
              className="space-y-2"
              onSubmit={async (e) => {
                e.preventDefault()
                if (spend !== null && spend > 0 && (await onPoints(spend))) setBill("")
              }}
            >
              <Label htmlFor={`bill-${card.id}`}>{t("loyalty.scan.bill")}</Label>
              <MoneyInput id={`bill-${card.id}`} value={bill} onChange={(e) => setBill(e.target.value)} />
              {spend !== null && spend > 0 ? (
                <p className="text-muted-foreground text-xs">{t("loyalty.scan.pointsPreview", { points: loyaltyAmount(t, type, points) })}</p>
              ) : null}
              <Button type="submit" className="w-full" disabled={busy || spend === null || spend <= 0}>
                {busy ? <Loader2 className="animate-spin" /> : null}
                {t("loyalty.scan.addPoints")}
              </Button>
            </form>
          )}
          <div>
            <h3 className="font-medium">{t("loyalty.card.rewards")}</h3>
            {byNumber && card.available_rewards?.length ? <p className="text-muted-foreground text-xs">{t("loyalty.scan.rewardsNeedQr")}</p> : null}
            {card.available_rewards?.length ? (
              <ul className="mt-2 border-t">
                {card.available_rewards.map((r) => (
                  <li key={r.id} className="gx-line flex items-center gap-4 py-3">
                    <IconChip tone={r.affordable ? "grn" : "dim"}>
                      <Gift className="size-5" aria-hidden />
                    </IconChip>
                    <div className="min-w-0 flex-1">
                      <p className="truncate font-medium">{r.name}</p>
                      <p className="text-muted-foreground text-xs">
                        {r.affordable ? loyaltyAmount(t, type, r.cost) : t("loyalty.card.missing", { missing: loyaltyAmount(t, type, r.cost - card.balance) })}
                      </p>
                    </div>
                    <Button
                      size="sm"
                      variant={r.affordable ? "default" : "outline"}
                      disabled={!r.affordable || busy || byNumber}
                      onClick={async () => {
                        const ok = await confirm({
                          title: t("loyalty.scan.redeemTitle", { name: r.name }),
                          description: t("loyalty.scan.redeemBody", { cost: loyaltyAmount(t, type, r.cost) }),
                          confirmLabel: t("loyalty.scan.redeem"),
                        })
                        if (ok) onReward(r)
                      }}
                    >
                      {t("loyalty.scan.redeem")}
                    </Button>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-muted-foreground mt-1">{t("loyalty.scan.noRewards")}</p>
            )}
          </div>
        </>
      )}
    </div>
  )
}
