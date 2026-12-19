"use client"

import { useRef, useState, type ReactNode } from "react"
import { ImageUp, Loader2, Trash2 } from "lucide-react"
import { toast } from "sonner"
import { Segmented } from "@/components/common/segmented"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Switch } from "@/components/ui/switch"
import { Textarea } from "@/components/ui/textarea"
import { ApiError, errorMessage } from "@/lib/api/client"
import { useLogoImage } from "@/lib/api/hooks"
import { useProgramImage, useSaveProgram, type ProgramImageKind } from "@/lib/api/loyalty"
import type { LoyaltyProgram } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

const HEX = /^#[0-9A-Fa-f]{6}$/
const URL_OK = /^https?:\/\/\S+\.\S+$/i
const PHONE_OK = /^\+?[0-9][0-9 ()/.-]{2,38}$/
const EMAIL_OK = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/** White on dark colours, near-black on light ones (as the server does). */
function autoText(hex: string): string {
  if (!HEX.test(hex)) return "#FFFFFF"
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
  return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255 > 0.6 ? "#111827" : "#FFFFFF"
}

type Info = {
  info_reservation_url: string
  info_phone: string
  info_email: string
  info_website: string
  info_address: string
  info_hours: string
  info_privacy_url: string
  info_menu_url: string
  info_review_url: string
  info_instagram_url: string
  info_facebook_url: string
  info_tiktok_url: string
}

/**
 * The look of the program's Wallet pass (colours, logo, strip picture, stamp icon) and the restaurant's info on its
 * back, with a live preview. Pictures are saved as soon as they are picked; colours and info with the button.
 */
export function WalletDesign({ program }: { program: LoyaltyProgram }) {
  const t = useT()
  const save = useSaveProgram()
  const [color, setColor] = useState(program.color)
  const [textAuto, setTextAuto] = useState(program.text_color === null)
  const [textColor, setTextColor] = useState(program.text_color ?? autoText(program.color))
  const [stampAuto, setStampAuto] = useState(program.stamp_color === null)
  const [stampColor, setStampColor] = useState(program.stamp_color ?? program.text_color ?? autoText(program.color))
  const [showName, setShowName] = useState(program.show_name)
  const [logoScale, setLogoScale] = useState(program.logo_scale)
  const [stripPosition, setStripPosition] = useState(program.strip_position)
  const [info, setInfo] = useState<Info>({
    info_reservation_url: program.info_reservation_url ?? "",
    info_phone: program.info_phone ?? "",
    info_email: program.info_email ?? "",
    info_website: program.info_website ?? "",
    info_address: program.info_address ?? "",
    info_hours: program.info_hours ?? "",
    info_privacy_url: program.info_privacy_url ?? "",
    info_menu_url: program.info_menu_url ?? "",
    info_review_url: program.info_review_url ?? "",
    info_instagram_url: program.info_instagram_url ?? "",
    info_facebook_url: program.info_facebook_url ?? "",
    info_tiktok_url: program.info_tiktok_url ?? "",
  })
  const [side, setSide] = useState<"front" | "back">("front")
  const [errors, setErrors] = useState<Record<string, string>>({})

  const logo = useLogoImage(program.logo_url ?? program.restaurant_logo_url)
  const strip = useLogoImage(program.strip_url)
  const stamp = useLogoImage(program.stamp_url)
  const icon = useLogoImage(program.icon_url)

  const text = textAuto ? autoText(color) : textColor
  const stampFill = stampAuto ? text : stampColor
  const urlOk = (v: string) => v.trim() === "" || URL_OK.test(v.trim())
  const fieldOk = {
    info_reservation_url: urlOk(info.info_reservation_url),
    info_website: urlOk(info.info_website),
    info_privacy_url: urlOk(info.info_privacy_url),
    info_menu_url: urlOk(info.info_menu_url),
    info_review_url: urlOk(info.info_review_url),
    info_instagram_url: urlOk(info.info_instagram_url),
    info_facebook_url: urlOk(info.info_facebook_url),
    info_tiktok_url: urlOk(info.info_tiktok_url),
    info_phone: info.info_phone.trim() === "" || PHONE_OK.test(info.info_phone.trim()),
    info_email: info.info_email.trim() === "" || EMAIL_OK.test(info.info_email.trim()),
  }
  const valid = HEX.test(color) && (textAuto || HEX.test(textColor)) && (stampAuto || HEX.test(stampColor)) && Object.values(fieldOk).every(Boolean)
  const setField = (key: keyof Info) => (e: { target: { value: string } }) => setInfo({ ...info, [key]: e.target.value })
  const err = (key: string) => (errors[key] ? <p className="text-destructive text-xs">{errors[key]}</p> : null)

  return (
    <form method="post"
      className="space-y-6"
      onSubmit={async (e) => {
        e.preventDefault()
        if (!valid) return
        setErrors({})
        const clean = (v: string) => (v.trim() === "" ? null : v.trim())
        try {
          await save.mutateAsync({
            id: program.id,
            input: {
              color: color.toUpperCase(),
              text_color: textAuto ? null : textColor.toUpperCase(),
              stamp_color: stampAuto ? null : stampColor.toUpperCase(),
              show_name: showName,
              logo_scale: logoScale,
              strip_position: stripPosition,
              info_reservation_url: clean(info.info_reservation_url),
              info_phone: clean(info.info_phone),
              info_email: clean(info.info_email),
              info_website: clean(info.info_website),
              info_address: clean(info.info_address),
              info_hours: clean(info.info_hours),
              info_privacy_url: clean(info.info_privacy_url),
              info_menu_url: clean(info.info_menu_url),
              info_review_url: clean(info.info_review_url),
              info_instagram_url: clean(info.info_instagram_url),
              info_facebook_url: clean(info.info_facebook_url),
              info_tiktok_url: clean(info.info_tiktok_url),
            },
          })
          toast.success(t("wallet.saved"))
        } catch (error) {
          if (error instanceof ApiError && error.code === "VALIDATION_FAILED") {
            setErrors(Object.fromEntries(Object.entries(error.fieldErrors).map(([f, m]) => [f, m[0] ?? ""])))
          }
          toast.error(errorMessage(error))
        }
      }}
    >
      <Card>
        <CardHeader>
          <CardTitle>{t("wallet.design.title")}</CardTitle>
          <CardDescription>{t("wallet.design.text")}</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-8 md:grid-cols-[1fr_300px]">
          <div className="space-y-5">
            <ColorField id="wallet-bg" label={t("wallet.design.background")} value={color} onChange={setColor} />
            <ColorField
              id="wallet-text"
              label={t("wallet.design.textColor")}
              value={text}
              onChange={setTextColor}
              auto={textAuto}
              onAuto={(on) => {
                setTextAuto(on)
                if (!on) setTextColor(text)
              }}
              autoLabel={t("wallet.design.auto")}
              hint={t("wallet.design.googleNote")}
            />
            {program.type === "stamps" ? (
              <ColorField
                id="wallet-stamp"
                label={t("wallet.design.stampColor")}
                value={stampFill}
                onChange={setStampColor}
                auto={stampAuto}
                onAuto={(on) => {
                  setStampAuto(on)
                  if (!on) setStampColor(stampFill)
                }}
                autoLabel={t("wallet.design.auto")}
              />
            ) : null}
            <div className="flex items-start justify-between gap-4">
              <div>
                <Label htmlFor="wallet-show-name">{t("wallet.design.showName")}</Label>
                <p className="text-muted-foreground text-xs">{t("wallet.design.showNameHint")}</p>
              </div>
              <Switch id="wallet-show-name" checked={showName} onCheckedChange={setShowName} />
            </div>
            <ImageField
              program={program}
              kind="logo"
              label={t("wallet.design.logo")}
              hint={t("wallet.design.logoHint")}
              preview={program.logo_url ? logo.data : undefined}
            />
            {logo.data ? (
              <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                  <Label htmlFor="wallet-logo-scale">{t("wallet.design.logoSize")}</Label>
                  <span className="text-muted-foreground text-xs tabular-nums">{logoScale} %</span>
                </div>
                <input
                  id="wallet-logo-scale"
                  type="range"
                  min={40}
                  max={100}
                  step={5}
                  value={logoScale}
                  onChange={(e) => setLogoScale(Number(e.target.value))}
                  className="accent-primary w-full"
                />
                <p className="text-muted-foreground text-xs">{t("wallet.design.logoSizeHint")}</p>
              </div>
            ) : null}
            <ImageField program={program} kind="icon" label={t("wallet.design.icon")} hint={t("wallet.design.iconHint")} preview={icon.data} />
            <ImageField
              program={program}
              kind="strip"
              label={t("wallet.design.strip")}
              hint={t(program.type === "stamps" ? "wallet.design.stripHint" : "wallet.design.stripHintPoints")}
              preview={strip.data}
            />
            {strip.data && program.strip_url ? (
              <div className="space-y-1.5">
                <div className="flex items-center justify-between gap-2">
                  <Label htmlFor="wallet-strip-position">{t("wallet.design.stripPosition")}</Label>
                  <span className="text-muted-foreground text-xs">
                    {t(stripPosition < 34 ? "wallet.design.stripTop" : stripPosition > 66 ? "wallet.design.stripBottom" : "wallet.design.stripMiddle")}
                  </span>
                </div>
                <input
                  id="wallet-strip-position"
                  type="range"
                  min={0}
                  max={100}
                  step={1}
                  value={stripPosition}
                  onChange={(e) => setStripPosition(Number(e.target.value))}
                  className="accent-primary w-full"
                />
                <p className="text-muted-foreground text-xs">{t("wallet.design.stripPositionHint")}</p>
              </div>
            ) : null}
            {program.type === "stamps" ? (
              <ImageField program={program} kind="stamp" label={t("wallet.design.stamp")} hint={t("wallet.design.stampHint")} preview={stamp.data} />
            ) : null}
          </div>

          <div className="space-y-3">
            <div className="flex items-center justify-between gap-2">
              <Label>{t("wallet.design.preview")}</Label>
              <Segmented
                value={side}
                onChange={setSide}
                label={t("wallet.design.preview")}
                options={[
                  { value: "front", label: t("wallet.design.front") },
                  { value: "back", label: t("wallet.design.back") },
                ]}
              />
            </div>
            {side === "front" ? (
              <PassFront
                program={program}
                background={HEX.test(color) ? color : "#1F2937"}
                text={text}
                stampColor={stampFill}
                showName={showName}
                logo={logo.data}
                logoScale={logoScale}
                stripPosition={stripPosition}
                strip={strip.data}
                stamp={stamp.data}
              />
            ) : (
              <PassBack program={program} info={info} />
            )}
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t("wallet.info.title")}</CardTitle>
          <CardDescription>{t("wallet.info.text")}</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <TextField
            id="info-reservation"
            label={t("wallet.info.reservation")}
            value={info.info_reservation_url}
            onChange={setField("info_reservation_url")}
            ok={fieldOk.info_reservation_url}
            placeholder="https://"
            type="url"
            error={err("info_reservation_url")}
          />
          <TextField
            id="info-phone"
            label={t("wallet.info.phone")}
            value={info.info_phone}
            onChange={setField("info_phone")}
            ok={fieldOk.info_phone}
            placeholder="+43 1 234 5678"
            type="tel"
            maxLength={40}
            error={err("info_phone")}
          />
          <TextField
            id="info-email"
            label={t("wallet.info.email")}
            value={info.info_email}
            onChange={setField("info_email")}
            ok={fieldOk.info_email}
            type="email"
            maxLength={190}
            error={err("info_email")}
          />
          <TextField
            id="info-website"
            label={t("wallet.info.website")}
            value={info.info_website}
            onChange={setField("info_website")}
            ok={fieldOk.info_website}
            placeholder={t("wallet.info.websitePlaceholder")}
            type="url"
            error={err("info_website")}
          />
          <div className="space-y-1.5">
            <Label htmlFor="info-address">{t("wallet.info.address")}</Label>
            <Textarea id="info-address" value={info.info_address} onChange={setField("info_address")} maxLength={300} rows={3} />
            {err("info_address")}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="info-hours">{t("wallet.info.hours")}</Label>
            <Textarea
              id="info-hours"
              value={info.info_hours}
              onChange={setField("info_hours")}
              maxLength={1000}
              rows={3}
              placeholder={t("wallet.info.hoursPlaceholder")}
            />
            {err("info_hours")}
          </div>
          <TextField
            id="info-privacy"
            label={t("wallet.info.privacy")}
            value={info.info_privacy_url}
            onChange={setField("info_privacy_url")}
            ok={fieldOk.info_privacy_url}
            placeholder="https://"
            type="url"
            error={err("info_privacy_url")}
          />
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t("wallet.links.title")}</CardTitle>
          <CardDescription>{t("wallet.links.text")}</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <TextField
            id="link-menu"
            label={t("wallet.links.menu")}
            value={info.info_menu_url}
            onChange={setField("info_menu_url")}
            ok={fieldOk.info_menu_url}
            placeholder="https://…/speisekarte"
            type="url"
            error={err("info_menu_url")}
          />
          <TextField
            id="link-review"
            label={t("wallet.links.review")}
            value={info.info_review_url}
            onChange={setField("info_review_url")}
            ok={fieldOk.info_review_url}
            placeholder="https://g.page/r/…/review"
            type="url"
            error={err("info_review_url")}
          />
          <TextField
            id="link-instagram"
            label={t("wallet.links.instagram")}
            value={info.info_instagram_url}
            onChange={setField("info_instagram_url")}
            ok={fieldOk.info_instagram_url}
            placeholder="https://instagram.com/…"
            type="url"
            error={err("info_instagram_url")}
          />
          <TextField
            id="link-facebook"
            label={t("wallet.links.facebook")}
            value={info.info_facebook_url}
            onChange={setField("info_facebook_url")}
            ok={fieldOk.info_facebook_url}
            placeholder="https://facebook.com/…"
            type="url"
            error={err("info_facebook_url")}
          />
          <TextField
            id="link-tiktok"
            label={t("wallet.links.tiktok")}
            value={info.info_tiktok_url}
            onChange={setField("info_tiktok_url")}
            ok={fieldOk.info_tiktok_url}
            placeholder="https://tiktok.com/@…"
            type="url"
            error={err("info_tiktok_url")}
          />
          <p className="text-muted-foreground text-xs sm:col-span-2">{t("wallet.links.reviewHint")}</p>
        </CardContent>
      </Card>

      <div className="flex justify-end">
        <Button type="submit" disabled={!valid || save.isPending}>
          {save.isPending ? <Loader2 className="animate-spin" /> : null}
          {t("wallet.save")}
        </Button>
      </div>
    </form>
  )
}

function ColorField({
  id,
  label,
  value,
  onChange,
  auto,
  onAuto,
  autoLabel,
  hint,
}: {
  id: string
  label: string
  value: string
  onChange: (v: string) => void
  auto?: boolean
  onAuto?: (on: boolean) => void
  autoLabel?: string
  hint?: string
}) {
  return (
    <div className="space-y-1.5">
      <div className="flex items-center justify-between gap-2">
        <Label htmlFor={id}>{label}</Label>
        {onAuto ? (
          <label className="text-muted-foreground flex items-center gap-2 text-xs">
            {autoLabel}
            <Switch checked={auto} onCheckedChange={onAuto} aria-label={`${label}: ${autoLabel}`} />
          </label>
        ) : null}
      </div>
      <div className="flex gap-2">
        <input
          type="color"
          aria-label={label}
          disabled={auto}
          value={HEX.test(value) ? value : "#000000"}
          onChange={(e) => onChange(e.target.value.toUpperCase())}
          className="h-9 w-12 shrink-0 cursor-pointer rounded-lg border bg-transparent p-1 disabled:cursor-default disabled:opacity-50"
        />
        <Input
          id={id}
          value={value}
          maxLength={7}
          disabled={auto}
          onChange={(e) => onChange(e.target.value)}
          className="font-mono"
          aria-invalid={!HEX.test(value)}
        />
      </div>
      {hint ? <p className="text-muted-foreground text-xs">{hint}</p> : null}
    </div>
  )
}

function TextField({
  id,
  label,
  value,
  onChange,
  ok,
  placeholder,
  type,
  maxLength = 500,
  error,
}: {
  id: string
  label: string
  value: string
  onChange: (e: { target: { value: string } }) => void
  ok: boolean
  placeholder?: string
  type: string
  maxLength?: number
  error: ReactNode
}) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} type={type} value={value} onChange={onChange} maxLength={maxLength} placeholder={placeholder} aria-invalid={!ok} />
      {error}
    </div>
  )
}

function ImageField({
  program,
  kind,
  label,
  hint,
  preview,
}: {
  program: LoyaltyProgram
  kind: ProgramImageKind
  label: string
  hint: string
  preview?: string
}) {
  const t = useT()
  const mutation = useProgramImage()
  const file = useRef<HTMLInputElement>(null)
  const urls: Record<ProgramImageKind, string | null> = { logo: program.logo_url, strip: program.strip_url, stamp: program.stamp_url, icon: program.icon_url }
  const has = urls[kind] !== null

  const run = async (picked: File | null) => {
    if (picked && picked.size > 4 * 1024 * 1024) {
      toast.error(t("wallet.design.tooBig"))
      return
    }
    try {
      await mutation.mutateAsync({ id: program.id, kind, file: picked })
      toast.success(t(picked ? "wallet.design.uploaded" : "wallet.design.removed"))
    } catch (error) {
      toast.error(errorMessage(error))
    }
  }

  return (
    <div className="space-y-2">
      <Label>{label}</Label>
      <div className="flex items-center gap-3">
        <div className={`bg-muted flex h-14 shrink-0 items-center justify-center overflow-hidden rounded-lg border ${kind === "strip" ? "w-36" : "w-20"}`}>
          {has && preview ? (
            // eslint-disable-next-line @next/next/no-img-element -- data: URL from the API
            <img src={preview} alt={label} className={kind === "strip" ? "h-full w-full object-cover" : "max-h-full max-w-full object-contain p-1"} />
          ) : (
            <ImageUp className="text-muted-foreground size-5" />
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          <input
            ref={file}
            type="file"
            accept="image/png,image/jpeg"
            className="hidden"
            onChange={(e) => {
              const picked = e.target.files?.[0] ?? null
              e.target.value = ""
              if (picked) void run(picked)
            }}
          />
          <Button type="button" variant="outline" size="sm" disabled={mutation.isPending} onClick={() => file.current?.click()}>
            {mutation.isPending ? <Loader2 className="animate-spin" /> : <ImageUp />}
            {t(has ? "wallet.design.replace" : "wallet.design.upload")}
          </Button>
          {has ? (
            <Button type="button" variant="ghost" size="sm" disabled={mutation.isPending} onClick={() => void run(null)}>
              <Trash2 /> {t("wallet.design.remove")}
            </Button>
          ) : null}
        </div>
      </div>
      <p className="text-muted-foreground text-xs">{hint}</p>
    </div>
  )
}

/** The front of the pass roughly as Apple Wallet shows it: logo row, strip with stamps, fields, QR. */
function PassFront({
  program,
  background,
  text,
  stampColor,
  showName,
  logo,
  logoScale,
  stripPosition,
  strip,
  stamp,
}: {
  program: LoyaltyProgram
  background: string
  text: string
  stampColor: string
  showName: boolean
  logo?: string
  logoScale: number
  stripPosition: number
  strip?: string
  stamp?: string
}) {
  const t = useT()
  const { user } = useAuth()
  const name = user?.restaurant?.name ?? program.name
  const stamps = program.type === "stamps"
  const required = Math.max(1, Math.min(50, program.stamps_required ?? 10))
  const collected = Math.min(required, Math.max(1, Math.round(required * 0.4)))
  const perRow = Math.min(10, required)
  const reward = program.rewards.find((r) => r.active) ?? program.rewards[0]
  const unit = t(stamps ? "loyalty.unit.stamps" : "loyalty.unit.points", { count: stamps ? required - collected : 120 })
  const small = { color: text, opacity: 0.85 }

  return (
    <div className="mx-auto w-full max-w-[300px] overflow-hidden rounded-2xl shadow-lg" style={{ background, color: text }}>
      <div className="flex items-center gap-2 px-3 pt-2 pb-2">
        {logo ? (
          // Apple's logo box: 160 × 50 pt, here 128 × 40 px; the logo takes logoScale % of its height, the rest is margin.
          <div className="flex h-10 max-w-[128px] shrink-0 items-center" style={{ paddingLeft: `${(40 * (100 - logoScale)) / 200}px` }}>
            {/* eslint-disable-next-line @next/next/no-img-element -- data: URL from the API */}
            <img src={logo} alt="" className="max-w-full object-contain" style={{ height: `${logoScale}%` }} />
          </div>
        ) : null}
        {showName || !logo ? <span className="truncate text-sm font-semibold">{name}</span> : null}
        <div className="ml-auto text-right">
          <p className="text-[9px] font-semibold uppercase" style={small}>
            {t(stamps ? "wallet.design.stamps" : "wallet.design.points")}
          </p>
          <p className="text-base leading-tight">{stamps ? `${collected} / ${required}` : "120"}</p>
        </div>
      </div>

      {stamps || strip ? (
        <div
          className="relative flex aspect-[375/123] w-full items-center justify-center"
          style={{ background: strip ? `center ${stripPosition}% / cover no-repeat url(${strip})` : background }}
        >
          {stamps ? (
            <div className="grid w-[76%] justify-items-center gap-y-1" style={{ gridTemplateColumns: `repeat(${perRow}, minmax(0, 1fr))` }}>
              {Array.from({ length: required }, (_, i) => {
                const filled = i < collected
                return (
                  <span
                    key={i}
                    className="flex aspect-square w-[78%] items-center justify-center rounded-full"
                    style={
                      filled
                        ? stamp
                          ? { background, border: `2px solid ${stampColor}` }
                          : { background: stampColor }
                        : { background: strip ? `${background}D0` : background, border: `2px solid ${stampColor}66` }
                    }
                  >
                    {filled && stamp ? (
                      // eslint-disable-next-line @next/next/no-img-element -- data: URL from the API
                      <img src={stamp} alt="" className="h-[60%] w-[60%] object-contain" />
                    ) : filled ? (
                      <span className="aspect-square w-[34%] rounded-full" style={{ background }} />
                    ) : null}
                  </span>
                )
              })}
            </div>
          ) : (
            <span className="absolute bottom-2 left-3 text-3xl font-light" style={{ color: text }}>
              120
            </span>
          )}
        </div>
      ) : (
        <div className="px-3 py-3 text-3xl font-light">120</div>
      )}

      <div className="flex justify-between gap-2 px-3 pt-2">
        <div>
          <p className="text-[9px] font-semibold uppercase" style={small}>
            {t("wallet.design.member")}
          </p>
          <p className="text-sm">{t("wallet.design.memberName")}</p>
        </div>
        {reward ? (
          <div className="min-w-0 text-right">
            <p className="truncate text-[9px] font-semibold uppercase" style={small}>
              {t("wallet.design.nextReward", { count: unit })}
            </p>
            <p className="truncate text-sm">{reward.name}</p>
          </div>
        ) : null}
      </div>
      <div className="px-3 pt-2">
        <p className="text-[9px] font-semibold uppercase" style={small}>
          {t("wallet.design.number")}
        </p>
        <p className="text-sm">1234 5678</p>
      </div>
      <div className="flex justify-center px-3 pt-4 pb-5">
        <div className="grid size-24 grid-cols-5 gap-0.5 rounded-lg bg-white p-2" aria-hidden>
          {Array.from({ length: 25 }, (_, i) => (
            <span key={i} className={[0, 1, 3, 5, 6, 8, 12, 14, 16, 18, 19, 20, 22, 24].includes(i) ? "bg-black" : "bg-white"} />
          ))}
        </div>
      </div>
    </div>
  )
}

/** The back of the pass: the info fields as Wallet lists them, links in blue. */
function PassBack({ program, info }: { program: LoyaltyProgram; info: Info }) {
  const t = useT()
  const v = (s: string) => s.trim()
  const rows: { label: string; value: string; link?: boolean }[] = []
  if (v(info.info_reservation_url)) rows.push({ label: t("wallet.info.reservation"), value: t("wallet.info.reservationLink"), link: true })
  if (v(info.info_phone)) rows.push({ label: t("wallet.info.phone"), value: v(info.info_phone), link: true })
  if (v(info.info_email)) rows.push({ label: t("wallet.info.email"), value: v(info.info_email), link: true })
  if (v(info.info_hours)) rows.push({ label: t("wallet.info.hours"), value: v(info.info_hours) })
  if (v(info.info_address)) rows.push({ label: t("wallet.info.address"), value: v(info.info_address) })
  if (v(info.info_website))
    rows.push({
      label: t("wallet.info.website"),
      value: v(info.info_website)
        .replace(/^https?:\/\//, "")
        .replace(/\/.*$/, ""),
      link: true,
    })
  for (const [key, name] of [
    ["info_menu_url", "menu"],
    ["info_review_url", "review"],
    ["info_instagram_url", "instagram"],
    ["info_facebook_url", "facebook"],
    ["info_tiktok_url", "tiktok"],
  ] as const) {
    if (v(info[key])) rows.push({ label: t(`wallet.links.${name}`), value: t(`wallet.links.${name}Link`), link: true })
  }
  if (v(info.info_privacy_url)) rows.push({ label: t("wallet.info.privacy"), value: t("wallet.info.privacyLink"), link: true })

  return (
    <div className="mx-auto w-full max-w-[300px] rounded-2xl border bg-white p-4 text-black shadow-lg">
      <p className="mb-3 text-center text-sm font-semibold">{program.name}</p>
      {rows.length ? (
        <ul className="divide-y divide-neutral-200">
          {rows.map((r) => (
            <li key={r.label} className="py-2">
              <p className="text-xs font-medium">{r.label}</p>
              <p className={`text-sm whitespace-pre-line ${r.link ? "text-[#0A84FF]" : "text-neutral-500"}`}>{r.value}</p>
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-neutral-500">{t("wallet.info.empty")}</p>
      )}
    </div>
  )
}
