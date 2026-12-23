"use client"

import { useState, type CSSProperties } from "react"
import Link from "next/link"
import { ChevronRight, Plus } from "lucide-react"
import { Button } from "@/components/ui/button"
import type { OverviewInsights, VoucherMedium } from "@/lib/api/types"
import { formatDate } from "@/lib/format"
import { formatMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

const LOOKS = [
  ["linear-gradient(150deg,#5a96ff,#1f5eff 50%,#1a1a9c)", "#fff"],
  ["#121316", "#fff"],
  ["linear-gradient(150deg,#ff7fb4,#e5307f 60%,#a01257)", "#fff"],
  ["linear-gradient(150deg,#ffffff,#dfe2ea)", "#111214"],
] as const

export const mediumLabel = (medium: VoucherMedium): MessageKey => `insights.medium.${medium}`

/** The vouchers with the highest balance as a stack of cards, and what all guests together still have. */
export function Purse({ data, restaurant, canSell }: { data: OverviewInsights; restaurant: string; canSell: boolean }) {
  const t = useT()
  const cards = data.top_vouchers
  const [picked, setPicked] = useState<number | null>(null)
  const open = Math.min(picked ?? cards.length - 1, cards.length - 1)
  const card = cards[open]
  const money = (value: number) => formatMoney(value, data.currency)

  return (
    <>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <h2 className="text-base font-semibold tracking-[-0.01em]">{t("insights.purse.title")}</h2>
          <p className="text-muted-foreground text-xs">{t("insights.purse.text")}</p>
        </div>
        {canSell ? (
          <Button asChild variant="outline">
            <Link href="/vouchers/new">
              <Plus /> {t("insights.purse.new")}
            </Link>
          </Button>
        ) : null}
      </div>
      {card ? (
        <>
          <div className="gx-purse">
            {cards.map((c, i) => (
              <button
                key={c.id}
                type="button"
                aria-pressed={i === open}
                aria-label={t("insights.purse.card", { last4: c.last4, balance: money(c.balance) })}
                onClick={() => setPicked(i)}
                className="focus-visible:ring-ring outline-none focus-visible:ring-3 focus-visible:ring-inset"
                style={{ "--b": LOOKS[i % 4]![0], "--f": LOOKS[i % 4]![1], "--k": i } as CSSProperties}
              >
                <span className="gx-shut text-sm">
                  <span className="truncate">{t(mediumLabel(c.medium))}</span>
                  <span className="tabular opacity-75">•• {c.last4}</span>
                  <span className="tabular ml-auto font-semibold">{money(c.balance)}</span>
                </span>
                <span className="gx-open">
                  <span className="flex items-center justify-between gap-4">
                    <span className="truncate font-semibold">{restaurant}</span>
                    <span className="shrink-0 text-xs opacity-75">{t(mediumLabel(c.medium))}</span>
                  </span>
                  <span className="tabular text-[40px] leading-12 font-semibold tracking-[-0.03em]">{money(c.balance)}</span>
                  <span className="tabular">•••• {c.last4}</span>
                </span>
              </button>
            ))}
          </div>
          <div className="flex items-center justify-between gap-4 pb-2">
            <div className="min-w-0">
              <p className="truncate font-semibold">{card.customer ?? t("insights.purse.noCustomer")}</p>
              <p className="text-muted-foreground truncate text-xs">
                {card.recipient_name
                  ? t("insights.purse.for", { name: card.recipient_name, date: formatDate(card.created_at) })
                  : t("insights.purse.sold", { date: formatDate(card.created_at) })}
              </p>
            </div>
            <Button asChild variant="outline">
              <Link href={`/vouchers/${card.id}`}>
                {t("insights.purse.open")} <ChevronRight />
              </Link>
            </Button>
          </div>
        </>
      ) : (
        <p className="py-8 text-sm">{t("insights.purse.empty")}</p>
      )}
      <dl className="mt-auto">
        <div className="flex items-baseline justify-between gap-2 border-b py-4 font-medium">
          <dt>{t("insights.purse.total")}</dt>
          <dd className="tabular">{money(data.outstanding.balance)}</dd>
        </div>
        {data.outstanding.media.map((m) => (
          <div key={m.medium} className="flex items-center gap-2 border-b py-3 font-medium last:border-b-0">
            <dt className="flex min-w-0 items-center gap-2">
              <span className="truncate">{t(mediumLabel(m.medium))}</span>{" "}
              <span className="text-muted-foreground tabular text-xs font-normal">{m.vouchers}</span>
            </dt>
            <dd className="tabular ml-auto">{money(m.balance)}</dd>
          </div>
        ))}
      </dl>
    </>
  )
}
