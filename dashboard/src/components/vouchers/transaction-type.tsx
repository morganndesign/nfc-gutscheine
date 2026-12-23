import { ArrowDown, ArrowUp, CreditCard, RotateCcw, Undo2 } from "lucide-react"
import { IconChip, type TagTone } from "@/components/design/tag"
import type { TransactionType } from "@/lib/api/types"
import { tr } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

const TYPES: Record<TransactionType, { label: MessageKey; icon: typeof CreditCard; tone: TagTone }> = {
  issue: { label: "transactionType.issue", icon: CreditCard, tone: "pri" },
  reload: { label: "transactionType.reload", icon: ArrowUp, tone: "grn" },
  redemption: { label: "transactionType.redemption", icon: ArrowDown, tone: "vio" },
  reversal: { label: "transactionType.reversal", icon: RotateCcw, tone: "dim" },
  refund: { label: "transactionType.refund", icon: Undo2, tone: "amber" },
}

export const TRANSACTION_TYPES = Object.keys(TYPES) as TransactionType[]

export function transactionLabelKey(type: TransactionType): MessageKey {
  return TYPES[type].label
}

/** The type in the current UI language (in components prefer `t(transactionLabelKey(type))`). */
export function transactionLabel(type: TransactionType): string {
  return tr(TYPES[type].label)
}

export function TransactionTypeIcon({ type, className }: { type: TransactionType; className?: string }) {
  const cfg = TYPES[type]
  const Icon = cfg.icon
  return (
    <IconChip tone={cfg.tone} className={className}>
      <Icon className="size-5" />
    </IconChip>
  )
}
