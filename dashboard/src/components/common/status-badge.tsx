"use client"

import { Ban, CheckCircle2, Circle, Clock, Globe, Heart, Undo2 } from "lucide-react"
import { Tag, type TagTone } from "@/components/design/tag"
import { cn } from "@/lib/utils"
import type { VoucherStatus } from "@/lib/api/types"
import { tr, useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

/** Expired and blocked vouchers keep their balance; refunded ones are closed; an empty active voucher is "Empty". */
const STATUS: Record<VoucherStatus | "empty", { label: MessageKey; tone: TagTone; icon: typeof Circle }> = {
  active: { label: "voucherStatus.active", tone: "grn", icon: CheckCircle2 },
  empty: { label: "voucherStatus.empty", tone: "dim", icon: Circle },
  blocked: { label: "voucherStatus.blocked", tone: "red", icon: Ban },
  expired: { label: "voucherStatus.expired", tone: "amber", icon: Clock },
  refunded: { label: "voucherStatus.refunded", tone: "dim", icon: Undo2 },
}

export const VOUCHER_STATUSES: VoucherStatus[] = ["active", "blocked", "expired", "refunded"]

export { displayStatus } from "@/lib/voucher-state"

export function statusLabelKey(status: VoucherStatus | "empty"): MessageKey {
  return STATUS[status].label
}

/** The status in the current UI language (outside React; in components prefer `t(statusLabelKey(status))`). */
export function statusLabel(status: VoucherStatus | "empty"): string {
  return tr(STATUS[status].label)
}

export function StatusBadge({
  status,
  className,
  size = "sm",
  label,
}: {
  status: VoucherStatus | "empty"
  className?: string
  size?: "sm" | "lg"
  /** Override the text, e.g. for guest-facing pages in the restaurant's language. */
  label?: string
}) {
  const t = useT()
  const cfg = STATUS[status]
  const Icon = cfg.icon
  return (
    <Tag tone={cfg.tone} className={cn(size === "lg" && "text-sm", className)}>
      <Icon className="size-4" aria-hidden />
      {label ?? t(cfg.label)}
    </Tag>
  )
}

/** Bought in the restaurant's online shop (decision 2026-10-06). */
export function OnlineBadge({ className }: { className?: string }) {
  const t = useT()
  return (
    <Tag tone="pri" className={className}>
      <Globe className="size-4" aria-hidden />
      {t("online.badge")}
    </Tag>
  )
}

/** A regular's loyalty voucher: the owner gave value without payment (decision 2026-10-05). */
export function LoyaltyBadge({ className }: { className?: string }) {
  const t = useT()
  return (
    <Tag tone="vio" className={className}>
      <Heart className="size-4" aria-hidden />
      {t("vouchers.loyalty.badge")}
    </Tag>
  )
}
