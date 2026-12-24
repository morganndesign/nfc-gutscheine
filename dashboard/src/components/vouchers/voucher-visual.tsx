"use client"

import { tilt } from "@/components/design/tilt"
import { useMediumLabel } from "@/components/vouchers/voucher-medium"
import type { VoucherMedium } from "@/lib/api/types"
import { formatMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"
import { cn } from "@/lib/utils"

/** A voucher as a gift card, for staff screens. Guests never see the voucher number. */
export function VoucherVisual({
  restaurantName,
  medium,
  balance,
  currency,
  holder,
  last4,
  muted,
  className,
}: {
  restaurantName: string
  medium: VoucherMedium
  balance: number
  currency: string
  /** Whom it is for, or who bought it. */
  holder?: string | null
  last4?: string
  /** Blocked, expired, refunded or empty. */
  muted?: boolean
  className?: string
}) {
  const mediumLabel = useMediumLabel()
  const t = useT()
  return (
    <div className={cn("gx-gift gx-in", className)} data-look={medium === "nfc_card" ? "card" : undefined} data-muted={muted || undefined} {...tilt}>
      <p className="flex justify-between gap-4 text-sm font-medium">
        <span className="truncate">{restaurantName}</span>
        <span className="shrink-0">{mediumLabel(medium)}</span>
      </p>
      <p className="tabular text-[40px] leading-12 font-semibold tracking-[-0.03em]">{formatMoney(balance, currency)}</p>
      <p className="tabular flex justify-between gap-4 text-sm font-medium">
        <span className="truncate">{holder ?? t("vouchers.col.voucher")}</span>
        {last4 ? <span className="shrink-0">•••• {last4}</span> : null}
      </p>
    </div>
  )
}
