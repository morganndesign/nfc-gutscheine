"use client"

import { useState } from "react"
import Link from "next/link"
import { Hint } from "@/components/design/panel"
import { Button } from "@/components/ui/button"
import type { LoyaltyInsights, OverviewInsights } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatNumber } from "@/lib/format"
import { formatMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"

/** Things worth doing today, one at a time: rewards nobody picked up, unused vouchers, what guests spend per visit. */
export function HintPanel({ vouchers, loyalty }: { vouchers?: OverviewInsights; loyalty?: LoyaltyInsights }) {
  const t = useT()
  const { can } = useAuth()
  const [picked, setPicked] = useState(0)

  const hints: { key: string; number: number; title: string; text: string; href?: string; action?: string }[] = []
  if (loyalty && loyalty.ready.count > 0) {
    const program = loyalty.programs.find((p) => p.reward_ready > 0) ?? loyalty.programs[0]
    hints.push({
      key: "waiting",
      number: loyalty.ready.count,
      title: t("insights.waiting.title", { count: loyalty.ready.count }),
      text: t("insights.waiting.text"),
      ...(program && can("loyalty.manage")
        ? { href: `/loyalty/programs/${program.id}?tab=messages&audience=reward_ready`, action: t("insights.writeMessage") }
        : {}),
    })
  }
  if (vouchers) {
    const money = (value: number) => formatMoney(value, vouchers.currency)
    const { count, amount } = vouchers.redemptions
    if (vouchers.unused.vouchers > 0) {
      hints.push({
        key: "unused",
        number: vouchers.unused.vouchers,
        title: t("insights.unused.title", { count: vouchers.unused.vouchers }),
        text: t("insights.unused.text", { balance: money(vouchers.unused.balance) }),
        ...(can("vouchers.view") ? { href: "/vouchers?unused=1", action: t("insights.unused.action") } : {}),
      })
    }
    // Always there, so the place of the hints is never empty.
    hints.push({
      key: "redeemed",
      number: count,
      title: t("insights.redeemed.title", { count }),
      text: t("insights.redeemed.text", { average: money(count ? Math.round(amount / count) : 0) }),
      ...(can("transactions.view") ? { href: "/transactions", action: t("insights.redeemed.action") } : {}),
    })
  }
  const hint = hints[Math.min(picked, hints.length - 1)]
  if (!hint) return null

  return (
    <Hint className="gx-c4 gx-w" order={4} kind={t("insights.hint")} number={formatNumber(hint.number)} title={hint.title} text={hint.text}>
      {hint.href ? (
        <Button asChild variant="outline">
          <Link href={hint.href}>{hint.action}</Link>
        </Button>
      ) : null}
      {hints.length > 1 ? (
        <div className="gx-pager">
          {hints.map((h, i) => (
            <button key={h.key} type="button" aria-pressed={h === hint} aria-label={t("insights.hintNumber", { number: i + 1 })} onClick={() => setPicked(i)} />
          ))}
        </div>
      ) : null}
    </Hint>
  )
}
