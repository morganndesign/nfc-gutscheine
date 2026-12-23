import type { ReactNode } from "react"
import { cn } from "@/lib/utils"

export type TagTone = "pri" | "grn" | "vio" | "red" | "amber" | "dim"

/** The colour a tone stands for. */
export const TONE: Record<TagTone, string> = {
  pri: "var(--pri)",
  grn: "var(--grn)",
  vio: "var(--vio)",
  red: "var(--red)",
  amber: "var(--amber)",
  dim: "var(--muted-foreground)",
}

/** The tone as text on its own tint, dark (or light) enough to read. */
const INK: Record<TagTone, string> = {
  pri: "var(--color-pri-ink)",
  grn: "var(--color-grn-ink)",
  vio: "var(--color-vio-ink)",
  red: "var(--color-red-ink)",
  amber: "var(--color-amber-ink)",
  dim: "color-mix(in srgb, var(--muted-foreground) 80%, var(--foreground))",
}

export function Tag({ tone = "dim", className, children }: { tone?: TagTone; className?: string; children: ReactNode }) {
  return (
    <span
      className={cn("inline-flex w-fit items-center gap-1 rounded-md px-2 py-1 text-xs font-medium whitespace-nowrap", className)}
      style={{ color: INK[tone], background: `color-mix(in srgb, ${TONE[tone]} 14%, transparent)` }}
    >
      {children}
    </span>
  )
}

/** A tinted icon in front of a booking or an entry. */
export function IconChip({ tone = "dim", className, children }: { tone?: TagTone; className?: string; children: ReactNode }) {
  return (
    <span
      className={cn("flex size-10 shrink-0 items-center justify-center rounded-lg", className)}
      style={{ color: TONE[tone], background: `color-mix(in srgb, ${TONE[tone]} 14%, transparent)` }}
      aria-hidden
    >
      {children}
    </span>
  )
}

/** A single fact beside a heading, such as the strongest day. */
export function Chip({ label, children }: { label?: ReactNode; children: ReactNode }) {
  return (
    <span className="bg-field inline-flex shrink-0 items-center gap-2 rounded-md px-2 py-1 text-xs font-medium whitespace-nowrap shadow-[0_2px_8px_#0000001f]">
      {label ? <span className="text-muted-foreground font-normal">{label}</span> : null}
      {children}
    </span>
  )
}
