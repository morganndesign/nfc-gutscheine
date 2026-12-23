"use client"

import { ChevronRight } from "lucide-react"
import { Avatar } from "@/components/design/avatar"
import { useDebounce } from "@/hooks/use-debounce"
import { useLoyaltyCards } from "@/lib/api/loyalty"
import type { LoyaltyCard } from "@/lib/api/types"
import { useT } from "@/lib/i18n"

/** The guests who were here last, or those matching what is typed; picking one opens their card by its number. */
export function GuestSearch({ search, disabled, onPick }: { search: string; disabled: boolean; onPick: (card: LoyaltyCard) => void }) {
  const t = useT()
  const text = useDebounce(search.trim())
  // A scanned code typed by a hand scanner is no name to look for.
  const code = text.length > 40
  const cards = useLoyaltyCards({ search: code ? undefined : text, status: "active" }, 1)
  const list = (cards.data?.data ?? []).filter((card) => text || card.last_visit_at).slice(0, text ? 6 : 4)
  if (code || cards.isLoading) return null
  return (
    <div>
      <h2 className="text-muted-foreground pb-1 font-medium">{t(text ? "insights.till.matches" : "insights.till.recent")}</h2>
      {list.length ? (
        <ul className="border-t">
          {list.map((card) => {
            const name = card.customer?.full_name || card.customer?.email || card.number
            return (
              <li key={card.id} className="gx-line">
                <button
                  type="button"
                  disabled={disabled}
                  onClick={() => onPick(card)}
                  className="hover:bg-field focus-visible:ring-ring/50 -mx-2 flex w-[calc(100%+16px)] cursor-pointer items-center gap-4 rounded-xl px-2 py-2 text-left outline-none focus-visible:ring-3"
                >
                  <Avatar name={name} seed={card.customer?.id} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium">{name}</span>
                    <span className="tabular text-muted-foreground block truncate text-xs">
                      {card.number}
                      {card.program && !card.one_card ? `, ${card.program.name}` : ""}
                    </span>
                  </span>
                  <ChevronRight className="size-5 shrink-0" aria-hidden />
                </button>
              </li>
            )
          })}
        </ul>
      ) : (
        <p className="py-4">{t(text ? "insights.till.none" : "insights.guests.topNone")}</p>
      )}
    </div>
  )
}
