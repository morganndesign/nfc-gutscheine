"use client"

import type { CSSProperties, ReactNode } from "react"
import { Star } from "lucide-react"
import { useLogoImage } from "@/lib/api/hooks"
import type { LoyaltyProgram, LoyaltyProgramType } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatNumber, todayInput } from "@/lib/format"
import { formatBucket } from "@/lib/chart-dates"
import { useT } from "@/lib/i18n"
import { cn } from "@/lib/utils"

const HEX = /^#[0-9A-Fa-f]{6}$/

function luminance(hex: string): number {
  const [r = 0, g = 0, b = 0] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
  return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255
}

/** White on dark colours, near-black on light ones (as the server does). */
export function autoText(hex: string): string {
  if (!HEX.test(hex)) return "#FFFFFF"
  return luminance(hex) > 0.6 ? "#111827" : "#FFFFFF"
}

export type PassLook = {
  color: string
  text: string
  stamp: string
  showName: boolean
  logoScale: number
  stripPosition: number
  /** data: URLs of the pictures. */
  logo?: string
  strip?: string
  stampImage?: string
  icon?: string
}

/** A saved program's look with its pictures. */
export function useProgramLook(program: LoyaltyProgram): PassLook {
  const logo = useLogoImage(program.logo_url ?? program.restaurant_logo_url)
  const strip = useLogoImage(program.strip_url)
  const stampImage = useLogoImage(program.stamp_url)
  const icon = useLogoImage(program.icon_url)
  const text = program.text_color ?? autoText(program.color)
  return {
    color: program.color,
    text,
    stamp: program.stamp_color ?? text,
    showName: program.show_name,
    logoScale: program.logo_scale,
    stripPosition: program.strip_position,
    logo: logo.data,
    strip: strip.data,
    stampImage: stampImage.data,
    icon: icon.data,
  }
}

/** The colours the design's pass classes read. */
export function passColors(look: Pick<PassLook, "color" | "text" | "stamp">): CSSProperties {
  const color = HEX.test(look.color) ? look.color : "#1F2937"
  return { "--pc": color, "--pt": look.text, "--sc": look.stamp, "--sk": color } as CSSProperties
}

/** The front of a guest's pass, roughly as Apple Wallet shows it: logo row, strip with stamps, fields, QR. */
export function WalletPass({
  look,
  type,
  balance,
  required,
  fields,
  qr,
  fresh = 0,
  celebrate,
  className,
}: {
  look: PassLook
  type: LoyaltyProgramType
  balance: number
  required: number | null
  /** Up to four fields under the strip, left and right in turn. */
  fields: { label: string; value: ReactNode }[]
  qr?: boolean
  /** How many of the last stamps were just given: they land one after the other. */
  fresh?: number
  /** The card has just become full. */
  celebrate?: boolean
  className?: string
}) {
  const t = useT()
  const { user } = useAuth()
  const stamps = type === "stamps"
  const total = stamps ? Math.max(1, Math.min(50, required ?? 10)) : 0
  const filled = Math.min(total, balance)
  const columns = total <= 10 ? total : Math.min(10, Math.ceil(total / 2))
  return (
    <div className={cn("gx-pass", celebrate && "gx-full", className)} style={passColors(look)}>
      <div className="flex min-h-20 items-center justify-between gap-4 px-4 py-4">
        <div className="flex min-w-0 items-center gap-2">
          {look.logo ? (
            // Apple's logo box: 160 × 50 pt; the logo takes logoScale % of its height, the rest is margin.
            <span className="flex h-12 max-w-[152px] shrink-0 items-center">
              {/* eslint-disable-next-line @next/next/no-img-element -- data: URL from the API */}
              <img src={look.logo} alt="" className="max-w-full object-contain" style={{ height: `${look.logoScale}%` }} />
            </span>
          ) : null}
          {look.showName || !look.logo ? (
            <span className={cn("truncate font-semibold tracking-[-0.02em]", look.logo ? "text-base" : "text-2xl leading-8")}>
              {user?.restaurant?.name ?? ""}
            </span>
          ) : null}
        </div>
        <div className="shrink-0 text-right">
          <small>{t(stamps ? "wallet.design.stamps" : "wallet.design.points")}</small>
          <span className="tabular">{stamps ? `${balance} / ${total}` : formatNumber(balance)}</span>
        </div>
      </div>
      <div className="gx-strip h-auto min-h-32 py-4" style={look.strip ? undefined : { background: "transparent" }}>
        {look.strip ? (
          // eslint-disable-next-line @next/next/no-img-element -- data: URL from the API
          <img src={look.strip} alt="" style={{ objectPosition: `50% ${look.stripPosition}%` }} />
        ) : null}
        {stamps ? (
          <div
            className="gx-stamps"
            style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, ${columns > 7 ? 32 : 40}px))`, gap: total > 20 ? 4 : undefined }}
            aria-hidden
          >
            {Array.from({ length: total }, (_, i) => {
              const on = i < filled
              return (
                <i
                  key={`${i}-${on}`}
                  data-on={on || undefined}
                  data-new={(on && i >= filled - fresh) || undefined}
                  style={
                    {
                      "--k": i - Math.max(0, filled - fresh),
                      "--j": i,
                      ...(on && look.stampImage ? { background: "var(--pc)" } : {}),
                    } as CSSProperties
                  }
                >
                  {on && look.stampImage ? (
                    // eslint-disable-next-line @next/next/no-img-element -- data: URL from the API
                    <img src={look.stampImage} alt="" className="size-[62%] object-contain" />
                  ) : null}
                </i>
              )
            })}
          </div>
        ) : (
          <span className="tabular relative w-full px-4 text-[40px] leading-12 font-light">{formatNumber(balance)}</span>
        )}
      </div>
      <div className="grid grid-cols-2 gap-x-4 gap-y-3 p-4">
        {fields.map((field, i) => (
          <div key={field.label} className={cn("min-w-0", i % 2 && "text-right")}>
            <small className="truncate">{field.label}</small>
            <p className="truncate">{field.value}</p>
          </div>
        ))}
      </div>
      {qr ? <SampleQr /> : null}
      {celebrate
        ? Array.from({ length: 17 }, (_, k) => (
            <span key={k} className="gx-confetti" style={{ "--k": k, "--h": (k * 83) % 260 } as CSSProperties} aria-hidden />
          ))
        : null}
    </div>
  )
}

const QR = 21

/** Looks like a QR code, but carries nothing: the guest's real one is only on their phone. */
function SampleQr() {
  const finder = (x: number, y: number) => {
    for (const [fx, fy] of [
      [0, 0],
      [QR - 7, 0],
      [0, QR - 7],
    ] as const) {
      const dx = x - fx
      const dy = y - fy
      if (dx >= -1 && dx <= 7 && dy >= -1 && dy <= 7) {
        const ring = Math.max(Math.abs(dx - 3), Math.abs(dy - 3))
        return ring === 3 || ring <= 1
      }
    }
    return null
  }
  let path = ""
  for (let y = 0; y < QR; y++) {
    for (let x = 0; x < QR; x++) {
      if (finder(x, y) ?? (x * 7 + y * 13 + x * y) % 5 < 2) path += `M${x} ${y}h1v1h-1z`
    }
  }
  return (
    <div className="mx-auto mb-6 size-32 rounded-2xl bg-white p-3" aria-hidden>
      <svg viewBox={`0 0 ${QR} ${QR}`} className="size-full" shapeRendering="crispEdges">
        <path d={path} fill="#111" />
      </svg>
    </div>
  )
}

/** The pass's own fields for a sample guest: what the owner sees while designing. */
export function sampleFields(t: ReturnType<typeof useT>, program: LoyaltyProgram, balance: number): { label: string; value: ReactNode }[] {
  const reward = program.rewards.find((r) => r.active) ?? program.rewards[0]
  const missing = Math.max(0, (reward?.cost ?? 0) - balance)
  return [
    { label: t("wallet.design.member"), value: t("wallet.design.memberName") },
    reward
      ? {
          label:
            missing > 0
              ? t("wallet.design.nextReward", { count: t(program.type === "stamps" ? "loyalty.unit.stamps" : "loyalty.unit.points", { count: missing }) })
              : t("insights.pass.ready"),
          value: reward.name,
        }
      : { label: t("insights.pass.program"), value: program.name },
    { label: t("wallet.design.number"), value: "1234 5678" },
    ...(reward ? [{ label: t("insights.pass.program"), value: program.name }] : []),
  ]
}

/** How a message reaches the guest: on the phone's lock screen. */
export function LockScreen({ look, text }: { look: PassLook; text: string }) {
  const { user } = useAuth()
  const picture = look.icon ?? look.logo
  return (
    <div className="gx-lock" style={passColors(look)}>
      <p>{formatBucket(todayInput(), { weekday: "long", day: "numeric", month: "long" })}</p>
      <time>9:41</time>
      <div className="gx-note">
        <span className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl" style={{ background: "var(--pc)", color: "var(--pt)" }}>
          {picture ? (
            // eslint-disable-next-line @next/next/no-img-element -- data: URL from the API
            <img src={picture} alt="" className={look.icon ? "size-full object-cover" : "max-h-full max-w-full object-contain p-1"} />
          ) : (
            <Star className="size-5" aria-hidden />
          )}
        </span>
        <div className="min-w-0">
          <p className="truncate font-semibold">{user?.restaurant?.name}</p>
          <p className="leading-5 [overflow-wrap:anywhere]">{text}</p>
        </div>
      </div>
    </div>
  )
}
