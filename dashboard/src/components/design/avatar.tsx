import { cn } from "@/lib/utils"

const HUES = [
  ["#5a96ff", "#1a1a9c"],
  ["#ff7fb4", "#a01257"],
  ["#4b4e58", "#121316"],
  ["#4fc98a", "#0b5f6e"],
  ["#ffb27a", "#c43c5e"],
  ["#a78bff", "#4a1fa8"],
] as const

export function hueOf(seed: string): number {
  let sum = 0
  for (const char of seed) sum = (sum * 31 + (char.codePointAt(0) ?? 0)) % 9973
  return sum % HUES.length
}

/** Initials on a gradient; the same name always gets the same colour. */
export function Avatar({ name, seed, className }: { name: string; seed?: string; className?: string }) {
  const [from, to] = HUES[hueOf(seed ?? name)]!
  const letters = name
    .split(/\s+/)
    .map((part) => [...part][0] ?? "")
    .join("")
    .slice(0, 2)
    .toUpperCase()
  return (
    <span
      className={cn("flex size-10 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white", className)}
      style={{ background: `linear-gradient(145deg, ${from}, ${to})` }}
      aria-hidden
    >
      {letters}
    </span>
  )
}
