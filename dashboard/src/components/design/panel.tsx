import type { CSSProperties, ReactNode } from "react"
import { cn } from "@/lib/utils"

/** A card of the design with its heading; `order` staggers the entrance. */
export function Panel({
  title,
  description,
  aside,
  order = 0,
  className,
  children,
}: {
  title?: ReactNode
  description?: ReactNode
  aside?: ReactNode
  order?: number
  className?: string
  children?: ReactNode
}) {
  return (
    <section className={cn("gx-card gx-in flex flex-col", className)} style={{ "--n": order } as CSSProperties}>
      {title ? (
        <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
          <div className="min-w-0">
            <h2 className="text-base font-semibold tracking-[-0.01em]">{title}</h2>
            {description ? <p className="text-muted-foreground text-xs">{description}</p> : null}
          </div>
          {aside}
        </div>
      ) : null}
      {children}
    </section>
  )
}

const LOOKS = { blue: undefined, pink: "pink", green: "green" } as const

/** A coloured card that points at something to do. */
export function Hint({
  kind,
  number,
  title,
  text,
  look = "blue",
  order = 2,
  className,
  children,
}: {
  kind: string
  number: ReactNode
  title: ReactNode
  text?: ReactNode
  look?: keyof typeof LOOKS
  order?: number
  className?: string
  children?: ReactNode
}) {
  return (
    <section className={cn("gx-card gx-hint gx-in", className)} data-look={LOOKS[look]} style={{ "--n": order } as CSSProperties}>
      <svg viewBox="0 0 34 34" aria-hidden="true">
        <path d="M4 11a3 3 0 0 1 3-3h20a3 3 0 0 1 3 3v3a3 3 0 0 0 0 6v3a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3v-3a3 3 0 0 0 0-6z" />
      </svg>
      <span className="gx-kind">{kind}</span>
      <div className="gx-number tabular">{number}</div>
      <div className="gx-text">
        <h2 className="text-base font-semibold">{title}</h2>
        {text ? <p className="text-sm">{text}</p> : null}
      </div>
      {children}
    </section>
  )
}
