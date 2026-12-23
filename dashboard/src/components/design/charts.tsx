import type { CSSProperties, ReactNode } from "react"
import { TONE, type TagTone } from "@/components/design/tag"
import { cn } from "@/lib/utils"

const css = (vars: Record<string, string | number>) => vars as CSSProperties
const columns = (n: number) => `repeat(${n}, minmax(0, 1fr))`

/** A figure whose digits roll into place. Screen readers get the plain text. */
export function Roll({ value, className }: { value: string; className?: string }) {
  return (
    <div className={cn("gx-big", className)}>
      <span className="sr-only">{value}</span>
      {[...value].map((char, i) =>
        /\d/.test(char) ? (
          <span key={value.length - i} className="gx-digit" aria-hidden="true">
            <span style={css({ "--b": char })}>
              {[..."0123456789"].map((digit) => (
                <span key={digit}>{digit}</span>
              ))}
            </span>
          </span>
        ) : (
          <span key={value.length - i} aria-hidden="true" className="whitespace-pre">
            {char}
          </span>
        ),
      )}
    </div>
  )
}

export type StairStep = { key: string; label: string; value: number; figure?: ReactNode; note?: ReactNode; tip: string }

/** Steps side by side with a slope between them; `active` stays lit until another one is pointed at. */
export function Stair({ steps, active, tone = "pri", className }: { steps: StairStep[]; active: number; tone?: "pri" | "vio" | "grn"; className?: string }) {
  const max = Math.max(...steps.map((s) => s.value), 1)
  const height = (s: StairStep) => (s.value > 0 ? Math.max(3, (s.value / max) * 88) : 1)
  return (
    <div
      className={cn("gx-stair", tone === "vio" && "gx-vio", tone === "grn" && "gx-grn", className)}
      data-many={steps.length > 4 || undefined}
      style={{ gridTemplateColumns: columns(steps.length) }}
    >
      {steps.map((step, i) => {
        const h = height(step)
        const next = steps[i + 1] ? height(steps[i + 1]!) : h
        const top = Math.max(h, next)
        return (
          <div key={step.key} data-on={i === active || undefined} data-tip={step.tip}>
            <p className="gx-label">
              {step.label}
              <b className="tabular">{step.figure ?? step.value}</b>
              {step.note}
            </p>
            <div className="gx-plot" aria-hidden="true">
              <s style={css({ "--h": `${h}%` })} />
              <u className="gx-h" style={css({ "--h": `${h}%`, "--k": i })} />
              {i < steps.length - 1 ? (
                <em style={css({ "--h": `${top}%`, "--a": `${(1 - h / top) * 100}%`, "--d": `${(1 - next / top) * 100}%`, "--k": i })} />
              ) : null}
            </div>
          </div>
        )
      })}
    </div>
  )
}

/** Mon to Sun, a column of dots each; the strongest day is solid. */
export function DotWeek({
  days,
  tone,
  rows = 7,
  className,
}: {
  days: { key: number; label: string; value: number; tip: string }[]
  tone: TagTone
  /** How many dots the strongest day gets. */
  rows?: number
  className?: string
}) {
  const max = Math.max(...days.map((d) => d.value), 1)
  const strongest = days.findIndex((d) => d.value === max)
  return (
    <div className={cn("gx-dots", className)} style={css({ "--c": TONE[tone] })}>
      {days.map((day, i) => {
        const dots = day.value > 0 ? Math.max(1, Math.round((day.value / max) * rows)) : 0
        return (
          <div key={day.key} data-max={i === strongest || undefined} data-tip={day.tip}>
            {Array.from({ length: dots }, (_, q) => (
              <i key={q} style={css({ "--k": i * 3 + dots - q })} aria-hidden="true" />
            ))}
            <span className="sr-only">{day.tip}</span>
            <span aria-hidden="true">{day.label}</span>
          </div>
        )
      })}
    </div>
  )
}

/** Money in upwards, money out downwards, on one scale. */
export function Mirror({ bars, label, from, to }: { bars: { key: string; up: number; down: number; tip: string }[]; label: string; from: string; to: string }) {
  const up = Math.max(...bars.map((b) => b.up), 1)
  const down = Math.max(...bars.map((b) => b.down), 1)
  return (
    <>
      <div
        className="gx-mirror"
        role="img"
        aria-label={label}
        style={{ gridTemplateColumns: columns(bars.length), ...css({ "--u": `${(up / (up + down)) * 100}%`, "--o": `${(down / (up + down)) * 100}%` }) }}
      >
        {bars.map((bar, i) => (
          <div key={bar.key} data-tip={bar.tip}>
            <span>
              <i className="gx-h" style={css({ "--h": `${(bar.up / up) * 100}%`, "--k": i })} />
            </span>
            <span>
              <i className="gx-h" style={css({ "--h": `${(bar.down / down) * 100}%`, "--k": i })} />
            </span>
          </div>
        ))}
      </div>
      <Axis from={from} to={to} />
    </>
  )
}

export function Axis({ from, to }: { from: string; to: string }) {
  return (
    <div className="text-muted-foreground mt-2 flex justify-between gap-4 text-xs">
      <span>{from}</span>
      <span>{to}</span>
    </div>
  )
}

/** Upright bars; `active` is drawn solid. A bar without a label still counts. */
export function Bars({
  bars,
  active,
  tone = "pri",
  label,
}: {
  bars: { key: string; label: string; value: number; tip: string }[]
  active: number
  tone?: TagTone
  label: string
}) {
  const max = Math.max(...bars.map((b) => b.value), 1)
  return (
    <div className="gx-bars" role="img" aria-label={label} style={{ gridTemplateColumns: columns(bars.length), ...css({ "--strong": TONE[tone] }) }}>
      {bars.map((bar, i) => (
        <div key={bar.key} data-tip={bar.tip} data-on={i === active || undefined}>
          <i className="gx-h" style={css({ "--c": TONE[tone], "--h": `${(bar.value / max) * 100}%`, "--k": i })} />
          <span>{bar.label || "\u00a0"}</span>
        </div>
      ))}
    </div>
  )
}

/** One value per day as a step line, with the peak called out above it. */
export function StepChart({
  points,
  peakLabel,
  label,
  from,
  to,
}: {
  points: { key: string; value: number; tip: string }[]
  peakLabel: string
  label: string
  from: string
  to: string
}) {
  const max = Math.max(...points.map((p) => p.value), 1)
  const width = 100 / Math.max(points.length, 1)
  const y = (value: number) => 100 - (value / max) * 92
  const peak = points.findIndex((p) => p.value === max)
  const line = points.map((p, i) => `${i ? "L" : "M"}${i * width * 3} ${y(p.value)}L${(i + 1) * width * 3} ${y(p.value)}`).join("")
  const clip = points.map((p, i) => `${i * width}% ${y(p.value)}%,${(i + 1) * width}% ${y(p.value)}%,`).join("")
  return (
    <>
      <div className="gx-step" role="img" aria-label={label}>
        <div className="gx-fall" style={{ clipPath: `polygon(${clip}100% 100%,0 100%)` }} />
        <svg viewBox="0 0 300 100" preserveAspectRatio="none" aria-hidden="true">
          <path d={line} />
        </svg>
        <div className="gx-hover">
          {points.map((p) => (
            <i key={p.key} data-tip={p.tip} />
          ))}
        </div>
        {peak >= 0 ? (
          <span
            className="gx-peak bg-field rounded-md px-2 py-1 text-xs font-medium whitespace-nowrap shadow-[0_2px_8px_#0000001f]"
            style={css({ "--x": `${(peak + 0.5) * width}%` })}
          >
            {peakLabel}
          </span>
        ) : null}
      </div>
      <Axis from={from} to={to} />
    </>
  )
}

/** What was left after each booking, over the life of a voucher. */
export function BalanceSteps({
  points,
  label,
  from,
  to,
}: {
  points: { key: string; at: number; value: number; tip: string }[]
  label: string
  from: string
  to: string
}) {
  if (points.length === 0) return null
  const start = points[0]!.at
  const end = Math.max(Date.now(), points[points.length - 1]!.at)
  const span = Math.max(end - start, 1)
  const max = Math.max(...points.map((p) => p.value), 1)
  const x = (at: number) => ((at - start) / span) * 100
  const y = (value: number) => 100 - (value / max) * 92
  const until = (i: number) => (points[i + 1] ? x(points[i + 1]!.at) : 100)
  const line = points.map((p, i) => `${i ? "L" : "M"}${x(p.at) * 3} ${y(p.value)}L${until(i) * 3} ${y(p.value)}`).join("")
  const clip = points.map((p, i) => `${x(p.at)}% ${y(p.value)}%,${until(i)}% ${y(p.value)}%,`).join("")
  return (
    <>
      <div className="gx-step gx-blue" role="img" aria-label={label}>
        <div className="gx-fall" style={{ clipPath: `polygon(${clip}100% 100%,0 100%)` }} />
        <svg viewBox="0 0 300 100" preserveAspectRatio="none" aria-hidden="true">
          <path d={line} />
        </svg>
        {points.map((p, i) => (
          <span key={p.key} className="gx-point" style={{ left: `${x(p.at)}%`, top: `${y(p.value)}%`, ...css({ "--k": i }) }} data-tip={p.tip} />
        ))}
      </div>
      <Axis from={from} to={to} />
    </>
  )
}

/** How a total splits up, one bar per part. */
export function Split({ parts }: { parts: { key: string; label: ReactNode; value: number; figure: ReactNode; tone: TagTone }[] }) {
  const total = Math.max(
    parts.reduce((sum, p) => sum + p.value, 0),
    1,
  )
  return (
    <div className="gx-split">
      {parts.map((part) => (
        <div key={part.key}>
          <p className="flex justify-between gap-4 text-sm">
            <span className="text-muted-foreground">{part.label}</span>
            <span className="tabular font-medium">{part.figure}</span>
          </p>
          <div className="gx-bar">
            <i className="gx-h" style={css({ "--c": TONE[part.tone], "--w": `${Math.max(0, (part.value / total) * 100)}%` })} />
          </div>
        </div>
      ))}
    </div>
  )
}

/** A thin line for one share, e.g. what is left on a card. */
export function ShareBar({ share, tone = "pri", hatched, className }: { share: number; tone?: TagTone; hatched?: boolean; className?: string }) {
  return (
    <div className={cn("gx-bar", className)} aria-hidden="true">
      <i
        className={hatched ? "gx-h" : undefined}
        style={{ ...(hatched ? {} : { background: TONE[tone] }), ...css({ "--c": TONE[tone], "--w": `${Math.min(100, Math.max(0, share * 100))}%` }) }}
      />
    </div>
  )
}
