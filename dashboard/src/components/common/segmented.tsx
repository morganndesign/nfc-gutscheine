"use client"

import type { ReactNode } from "react"
import { cn } from "@/lib/utils"

/**
 * A segmented control (looks like the tab list) for choosing one option that filters or switches the
 * content in place. Unlike Tabs it has no panels, so it is announced as a radio group.
 */
export function Segmented<T extends string>({
  value,
  onChange,
  options,
  label,
  className,
}: {
  value: T
  onChange: (value: T) => void
  options: { value: T; label: ReactNode }[]
  label: string
  className?: string
}) {
  return (
    <div
      role="radiogroup"
      aria-label={label}
      className={cn("bg-background inline-flex w-fit max-w-full [scrollbar-width:none] items-center overflow-x-auto rounded-lg p-1", className)}
    >
      {options.map((o) => {
        const active = o.value === value
        return (
          <button
            key={o.value}
            type="button"
            role="radio"
            aria-checked={active}
            onClick={() => onChange(o.value)}
            className={cn(
              "focus-visible:ring-ring/50 inline-flex min-h-10 flex-none cursor-pointer items-center justify-center gap-2 rounded-md px-4 text-xs font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-3 focus-visible:ring-inset",
              active ? "bg-field text-foreground shadow-[0_1px_4px_#0002]" : "text-muted-foreground hover:text-foreground",
            )}
          >
            {o.label}
          </button>
        )
      })}
    </div>
  )
}
