"use client"

import { useRef, useState, type CSSProperties, type ReactNode } from "react"
import { Bell, ChevronRight, ImageIcon, ImageUp, Link2, Loader2, Palette, Star, Trash2, Type, Undo2, type LucideIcon } from "lucide-react"
import { toast } from "sonner"
import { tilt } from "@/components/design/tilt"
import { autoText, LockScreen, passColors, sampleFields, useProgramLook, WalletPass } from "@/components/loyalty/wallet-pass"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Switch } from "@/components/ui/switch"
import { Textarea } from "@/components/ui/textarea"
import { ApiError, errorMessage } from "@/lib/api/client"
import { useProgramImage, useSaveProgram, type ProgramImageKind } from "@/lib/api/loyalty"
import type { LoyaltyProgram } from "@/lib/api/types"
import { useT, type MessageKey } from "@/lib/i18n"
import { cn } from "@/lib/utils"

const HEX = /^#[0-9A-Fa-f]{6}$/
const URL_OK = /^https?:\/\/\S+\.\S+$/i
const PHONE_OK = /^\+?[0-9][0-9 ()/.-]{2,38}$/
const EMAIL_OK = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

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

/** Everything the save button stores; pictures are stored as soon as they are picked. */
type Draft = {
  color: string
  textAuto: boolean
  textColor: string
  stampAuto: boolean
  stampColor: string
  showName: boolean
  logoScale: number
  stripPosition: number
  locationText: string
  info: Info
}

type Section = "style" | "logo" | "image" | "stamps" | "links" | "push"

const SECTIONS: { id: Section; icon: LucideIcon; label: MessageKey }[] = [
  { id: "style", icon: Palette, label: "insights.studio.style" },
  { id: "logo", icon: Type, label: "insights.studio.logo" },
  { id: "image", icon: ImageIcon, label: "insights.studio.image" },
  { id: "stamps", icon: Star, label: "insights.studio.stamps" },
  { id: "links", icon: Link2, label: "insights.studio.links" },
  { id: "push", icon: Bell, label: "insights.studio.push" },
]

/** Ready-made colours; without a stamp colour the stamps take the text colour. */
const STYLES: { label: MessageKey; color: string; stamp?: string }[] = [
  { label: "insights.studio.classic", color: "#B41313" },
  { label: "insights.studio.espresso", color: "#3B2219", stamp: "#F2C48D" },
  { label: "insights.studio.night", color: "#14171F", stamp: "#FFFFFF" },
  { label: "insights.studio.azure", color: "#1D3FAE" },
  { label: "insights.studio.garden", color: "#14533A", stamp: "#DCF28A" },
  { label: "insights.studio.rose", color: "#F3B6C8" },
]

function fromProgram(program: LoyaltyProgram): Draft {
  const text = program.text_color ?? autoText(program.color)
  return {
    color: program.color,
    textAuto: program.text_color === null,
    textColor: text,
    stampAuto: program.stamp_color === null,
    stampColor: program.stamp_color ?? text,
    showName: program.show_name,
    logoScale: program.logo_scale,
    stripPosition: program.strip_position,
    locationText: program.location_text ?? "",
    info: {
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
    },
  }
}

/**
 * The studio for the program's Wallet pass: the pass in the middle, the part to change picked in the dock below it.
 * Pictures are saved as soon as they are picked; everything else with the button.
 */
export function WalletDesign({ program }: { program: LoyaltyProgram }) {
  const t = useT()
  const save = useSaveProgram()
  const saved = useProgramLook(program)
  const [draft, setDraft] = useState(() => fromProgram(program))
  const [past, setPast] = useState<Draft[]>([])
  const lastChange = useRef({ key: "", at: 0 })
  const stampCard = program.type === "stamps"
  const required = Math.max(1, Math.min(50, program.stamps_required ?? 10))
  const [collected, setCollected] = useState(stampCard ? Math.max(1, Math.round(required * 0.4)) : 120)
  const [fresh, setFresh] = useState(0)
  const [section, setSection] = useState<Section>("style")
  const [errors, setErrors] = useState<Record<string, string>>({})

  // One step back per change; typing in the same field counts as one.
  const change = (patch: Partial<Draft>, key = Object.keys(patch).join()) => {
    const now = Date.now()
    if (key !== lastChange.current.key || now - lastChange.current.at > 1000) setPast((steps) => [...steps.slice(-49), draft])
    lastChange.current = { key, at: now }
    setDraft({ ...draft, ...patch })
  }
  const undo = () => {
    const previous = past.at(-1)
    if (!previous) return
    setDraft(previous)
    setPast(past.slice(0, -1))
    lastChange.current = { key: "", at: 0 }
  }

  const text = draft.textAuto ? autoText(draft.color) : draft.textColor
  const stampFill = draft.stampAuto ? text : draft.stampColor
  const look = {
    ...saved,
    color: draft.color,
    text,
    stamp: stampFill,
    showName: draft.showName,
    logoScale: draft.logoScale,
    stripPosition: draft.stripPosition,
  }
  const urlOk = (v: string) => v.trim() === "" || URL_OK.test(v.trim())
  const fieldOk = {
    info_reservation_url: urlOk(draft.info.info_reservation_url),
    info_website: urlOk(draft.info.info_website),
    info_privacy_url: urlOk(draft.info.info_privacy_url),
    info_menu_url: urlOk(draft.info.info_menu_url),
    info_review_url: urlOk(draft.info.info_review_url),
    info_instagram_url: urlOk(draft.info.info_instagram_url),
    info_facebook_url: urlOk(draft.info.info_facebook_url),
    info_tiktok_url: urlOk(draft.info.info_tiktok_url),
    info_phone: draft.info.info_phone.trim() === "" || PHONE_OK.test(draft.info.info_phone.trim()),
    info_email: draft.info.info_email.trim() === "" || EMAIL_OK.test(draft.info.info_email.trim()),
  }
  const linksOk = Object.values(fieldOk).every(Boolean)
  const colorsOk = HEX.test(draft.color) && (draft.textAuto || HEX.test(draft.textColor)) && (draft.stampAuto || HEX.test(draft.stampColor))
  const valid = colorsOk && linksOk
  const located = program.location_lat !== null && program.location_lng !== null
  const setField = (key: keyof Info) => (e: { target: { value: string } }) => change({ info: { ...draft.info, [key]: e.target.value } }, key)
  const err = (key: string) => (errors[key] ? <p className="text-destructive text-xs">{errors[key]}</p> : null)

  const submit = async () => {
    if (!valid) return
    setErrors({})
    const clean = (v: string) => (v.trim() === "" ? null : v.trim())
    try {
      await save.mutateAsync({
        id: program.id,
        input: {
          color: draft.color.toUpperCase(),
          text_color: draft.textAuto ? null : draft.textColor.toUpperCase(),
          stamp_color: draft.stampAuto ? null : draft.stampColor.toUpperCase(),
          show_name: draft.showName,
          logo_scale: draft.logoScale,
          strip_position: draft.stripPosition,
          ...(located ? { location_text: clean(draft.locationText) } : {}),
          info_reservation_url: clean(draft.info.info_reservation_url),
          info_phone: clean(draft.info.info_phone),
          info_email: clean(draft.info.info_email),
          info_website: clean(draft.info.info_website),
          info_address: clean(draft.info.info_address),
          info_hours: clean(draft.info.info_hours),
          info_privacy_url: clean(draft.info.info_privacy_url),
          info_menu_url: clean(draft.info.info_menu_url),
          info_review_url: clean(draft.info.info_review_url),
          info_instagram_url: clean(draft.info.info_instagram_url),
          info_facebook_url: clean(draft.info.info_facebook_url),
          info_tiktok_url: clean(draft.info.info_tiktok_url),
        },
      })
      toast.success(t("wallet.saved"))
    } catch (error) {
      if (error instanceof ApiError && error.code === "VALIDATION_FAILED") {
        setErrors(Object.fromEntries(Object.entries(error.fieldErrors).map(([f, m]) => [f, m[0] ?? ""])))
        if (Object.keys(error.fieldErrors).some((field) => field.startsWith("info_"))) setSection("links")
      }
      toast.error(errorMessage(error))
    }
  }

  const panels: Record<Section, ReactNode> = {
    style: (
      <>
        <Heading title={t("insights.studio.style")} text={t("insights.studio.styleText")} />
        <div className="grid grid-cols-3 gap-x-2 gap-y-4">
          {STYLES.map((style) => {
            const styleText = autoText(style.color)
            const on =
              draft.color.toUpperCase() === style.color &&
              draft.textAuto &&
              (style.stamp ? !draft.stampAuto && draft.stampColor.toUpperCase() === style.stamp : draft.stampAuto)
            return (
              <button
                key={style.label}
                type="button"
                aria-pressed={on}
                onClick={() => change({ color: style.color, textAuto: true, stampAuto: !style.stamp, stampColor: style.stamp ?? styleText }, style.label)}
                className={cn(
                  "group focus-visible:ring-ring/50 cursor-pointer rounded-2xl text-xs outline-none focus-visible:ring-3",
                  on ? "font-medium" : "text-muted-foreground hover:text-foreground",
                )}
              >
                <span
                  className={cn(
                    "mb-2 flex h-16 items-center justify-center gap-1 rounded-2xl transition-shadow",
                    on ? "ring-foreground ring-offset-card ring-2 ring-offset-2" : "",
                  )}
                  style={{ background: style.color, "--dot": style.stamp ?? styleText } as CSSProperties}
                  aria-hidden
                >
                  <i className="size-3 rounded-full bg-(--dot)" />
                  <i className="size-3 rounded-full bg-(--dot)" />
                  <i className="size-3 rounded-full border-2 border-(--dot)" />
                </span>
                {t(style.label)}
              </button>
            )
          })}
        </div>
        <ColorField id="wallet-bg" label={t("insights.studio.ownColor")} value={draft.color} onChange={(color) => change({ color })} />
        <details className="group/fine border-t pt-2" open={!draft.textAuto || undefined}>
          <summary className="text-muted-foreground hover:text-foreground flex min-h-12 cursor-pointer list-none items-center justify-between [&::-webkit-details-marker]:hidden">
            {t("insights.studio.fine")}
            <ChevronRight className="size-5 transition-transform group-open/fine:rotate-90" aria-hidden />
          </summary>
          <div className="space-y-2 pb-2">
            <ColorField
              id="wallet-text"
              label={t("wallet.design.textColor")}
              value={text}
              onChange={(textColor) => change({ textColor })}
              auto={draft.textAuto}
              onAuto={(textAuto) => change({ textAuto, ...(textAuto ? {} : { textColor: text }) }, "textAuto")}
              autoLabel={t("wallet.design.auto")}
              hint={t("wallet.design.googleNote")}
            />
            {stampCard ? (
              <ColorField
                id="wallet-stamp"
                label={t("wallet.design.stampColor")}
                value={stampFill}
                onChange={(stampColor) => change({ stampColor })}
                auto={draft.stampAuto}
                onAuto={(stampAuto) => change({ stampAuto, ...(stampAuto ? {} : { stampColor: stampFill }) }, "stampAuto")}
                autoLabel={t("wallet.design.auto")}
              />
            ) : null}
          </div>
        </details>
      </>
    ),
    logo: (
      <>
        <Heading title={t("wallet.design.logo")} text={t(look.logo ? "insights.studio.logoText" : "insights.studio.logoNone")} />
        <ImageField
          program={program}
          kind="logo"
          label={t("wallet.design.logo")}
          hint={t("wallet.design.logoHint")}
          preview={program.logo_url ? look.logo : undefined}
        />
        {look.logo ? (
          <RangeField
            id="wallet-logo-scale"
            label={t("wallet.design.logoSize")}
            figure={`${draft.logoScale} %`}
            min={40}
            step={5}
            value={draft.logoScale}
            onChange={(logoScale) => change({ logoScale })}
            hint={t("wallet.design.logoSizeHint")}
          />
        ) : null}
        <div className="flex items-start justify-between gap-4">
          <div>
            <Label htmlFor="wallet-show-name" className="font-normal">
              {t("wallet.design.showName")}
            </Label>
            <p className="text-muted-foreground text-xs">{t("wallet.design.showNameHint")}</p>
          </div>
          <Switch id="wallet-show-name" checked={draft.showName} onCheckedChange={(showName) => change({ showName })} />
        </div>
      </>
    ),
    image: (
      <>
        <Heading title={t("wallet.design.strip")} text={t(stampCard ? "wallet.design.stripHint" : "wallet.design.stripHintPoints")} />
        <ImageField program={program} kind="strip" label={t("insights.studio.image")} preview={look.strip} />
        {look.strip && program.strip_url ? (
          <RangeField
            id="wallet-strip-position"
            label={t("wallet.design.stripPosition")}
            figure={t(
              draft.stripPosition < 34 ? "wallet.design.stripTop" : draft.stripPosition > 66 ? "wallet.design.stripBottom" : "wallet.design.stripMiddle",
            )}
            min={0}
            step={1}
            value={draft.stripPosition}
            onChange={(stripPosition) => change({ stripPosition })}
            hint={t("wallet.design.stripPositionHint")}
          />
        ) : null}
      </>
    ),
    stamps: (
      <>
        <Heading title={t("insights.studio.stamps")} text={t("insights.studio.stampText")} />
        <ImageField program={program} kind="stamp" label={t("wallet.design.stamp")} hint={t("wallet.design.stampHint")} preview={look.stampImage} />
        <Button
          type="button"
          variant="outline"
          className="w-full"
          onClick={() => {
            setFresh(collected >= required ? 0 : 1)
            setCollected(collected >= required ? 0 : collected + 1)
          }}
        >
          {t(collected >= required ? "insights.studio.empty" : "insights.studio.try")}
        </Button>
      </>
    ),
    links: (
      <>
        <Heading title={t("insights.studio.linksTitle")} text={t("insights.studio.linksText")} />
        <TextField
          id="link-menu"
          label={t("wallet.links.menu")}
          value={draft.info.info_menu_url}
          onChange={setField("info_menu_url")}
          ok={fieldOk.info_menu_url}
          placeholder="https://…/speisekarte"
          type="url"
          error={err("info_menu_url")}
        />
        <TextField
          id="link-review"
          label={t("wallet.links.review")}
          value={draft.info.info_review_url}
          onChange={setField("info_review_url")}
          ok={fieldOk.info_review_url}
          placeholder="https://g.page/r/…/review"
          type="url"
          error={err("info_review_url")}
        />
        <p className="text-muted-foreground text-xs">{t("wallet.links.reviewHint")}</p>
        <TextField
          id="link-instagram"
          label={t("wallet.links.instagram")}
          value={draft.info.info_instagram_url}
          onChange={setField("info_instagram_url")}
          ok={fieldOk.info_instagram_url}
          placeholder="https://instagram.com/…"
          type="url"
          error={err("info_instagram_url")}
        />
        <TextField
          id="link-facebook"
          label={t("wallet.links.facebook")}
          value={draft.info.info_facebook_url}
          onChange={setField("info_facebook_url")}
          ok={fieldOk.info_facebook_url}
          placeholder="https://facebook.com/…"
          type="url"
          error={err("info_facebook_url")}
        />
        <TextField
          id="link-tiktok"
          label={t("wallet.links.tiktok")}
          value={draft.info.info_tiktok_url}
          onChange={setField("info_tiktok_url")}
          ok={fieldOk.info_tiktok_url}
          placeholder="https://tiktok.com/@…"
          type="url"
          error={err("info_tiktok_url")}
        />
        <h3 className="border-t pt-4 font-medium">{t("insights.studio.restaurant")}</h3>
        <TextField
          id="info-reservation"
          label={t("wallet.info.reservation")}
          value={draft.info.info_reservation_url}
          onChange={setField("info_reservation_url")}
          ok={fieldOk.info_reservation_url}
          placeholder="https://"
          type="url"
          error={err("info_reservation_url")}
        />
        <TextField
          id="info-phone"
          label={t("wallet.info.phone")}
          value={draft.info.info_phone}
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
          value={draft.info.info_email}
          onChange={setField("info_email")}
          ok={fieldOk.info_email}
          type="email"
          maxLength={190}
          error={err("info_email")}
        />
        <TextField
          id="info-website"
          label={t("wallet.info.website")}
          value={draft.info.info_website}
          onChange={setField("info_website")}
          ok={fieldOk.info_website}
          placeholder={t("wallet.info.websitePlaceholder")}
          type="url"
          error={err("info_website")}
        />
        <div className="space-y-1.5">
          <Label htmlFor="info-address">{t("wallet.info.address")}</Label>
          <Textarea id="info-address" value={draft.info.info_address} onChange={setField("info_address")} maxLength={300} rows={3} />
          {err("info_address")}
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="info-hours">{t("wallet.info.hours")}</Label>
          <Textarea
            id="info-hours"
            value={draft.info.info_hours}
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
          value={draft.info.info_privacy_url}
          onChange={setField("info_privacy_url")}
          ok={fieldOk.info_privacy_url}
          placeholder="https://"
          type="url"
          error={err("info_privacy_url")}
        />
      </>
    ),
    push: (
      <>
        <Heading title={t("insights.studio.pushTitle")} text={t("insights.studio.pushText")} />
        {located ? (
          <div className="space-y-1.5">
            <Label htmlFor="wallet-push-text">{t("insights.studio.pushLabel")}</Label>
            <Textarea
              id="wallet-push-text"
              value={draft.locationText}
              onChange={(e) => change({ locationText: e.target.value })}
              maxLength={120}
              rows={3}
              placeholder={t("loyalty.auto.locationTextPlaceholder", { name: program.name })}
            />
            {err("location_text")}
          </div>
        ) : (
          <p className="bg-surface text-muted-foreground rounded-2xl p-4 text-sm">{t("insights.studio.pushWhere")}</p>
        )}
        <ImageField program={program} kind="icon" label={t("wallet.design.icon")} hint={t("wallet.design.iconHint")} preview={look.icon} />
      </>
    ),
  }

  return (
    <form method="post"
      className="gx-card gx-in gx-studio"
      aria-label={t("wallet.design.title")}
      onSubmit={(e) => {
        e.preventDefault()
        void submit()
      }}
    >
      <div className="gx-studio-stage min-w-0" style={passColors(look)}>
        <div className="flex w-full max-w-[352px] flex-1 flex-col justify-center">
          {section === "push" ? (
            <LockScreen look={look} text={draft.locationText.trim() || t("insights.program.sampleNear")} />
          ) : (
            <div className="gx-flip" style={{ "--flip": section === "links" ? "180deg" : "0deg" } as CSSProperties} {...tilt}>
              <div>
                <div aria-hidden={section === "links"}>
                  <WalletPass
                    look={look}
                    type={program.type}
                    balance={collected}
                    required={program.stamps_required}
                    fields={sampleFields(t, program, collected)}
                    qr
                    fresh={fresh}
                    celebrate={stampCard && fresh > 0 && collected >= required}
                  />
                </div>
                <div aria-hidden={section !== "links"}>
                  <PassBack program={program} info={draft.info} />
                </div>
              </div>
            </div>
          )}
        </div>
        <div className="gx-dock" role="group" aria-label={t("insights.studio.dock")}>
          {SECTIONS.filter((x) => stampCard || x.id !== "stamps").map(({ id, icon: Icon, label }) => (
            <button
              key={id}
              type="button"
              aria-pressed={section === id}
              onClick={() => {
                setSection(id)
                setFresh(0)
              }}
            >
              <Icon className="size-6" aria-hidden />
              <span className="max-w-full truncate max-sm:text-[11px]">{t(label)}</span>
            </button>
          ))}
        </div>
      </div>
      <div className="gx-inspector">
        <div key={section} className="gx-in -m-1 space-y-6 overflow-y-auto p-1 lg:max-h-[600px]">
          {panels[section]}
        </div>
        <div className="space-y-2">
          {!linksOk && section !== "links" ? (
            <button type="button" className="text-destructive cursor-pointer text-xs underline" onClick={() => setSection("links")}>
              {t("insights.studio.linkWrong")}
            </button>
          ) : null}
          <div className="flex gap-2">
            <Button
              type="button"
              variant="outline"
              size="icon"
              disabled={!past.length}
              aria-label={t("insights.studio.undo")}
              title={t("insights.studio.undo")}
              onClick={undo}
            >
              <Undo2 />
            </Button>
            <Button type="submit" className="flex-1" disabled={!valid || save.isPending}>
              {save.isPending ? <Loader2 className="animate-spin" /> : null}
              {t("insights.studio.save")}
            </Button>
          </div>
        </div>
      </div>
    </form>
  )
}

function Heading({ title, text }: { title: string; text: string }) {
  return (
    <div>
      <h2 className="text-base font-semibold tracking-[-0.01em]">{title}</h2>
      <p className="text-muted-foreground text-xs">{text}</p>
    </div>
  )
}

function RangeField({
  id,
  label,
  figure,
  min,
  step,
  value,
  onChange,
  hint,
}: {
  id: string
  label: string
  figure: string
  min: number
  step: number
  value: number
  onChange: (value: number) => void
  hint: string
}) {
  return (
    <div className="space-y-2">
      <div className="flex items-center justify-between gap-2">
        <Label htmlFor={id} className="font-normal">
          {label}
        </Label>
        <span className="tabular text-muted-foreground text-xs">{figure}</span>
      </div>
      <input
        id={id}
        type="range"
        min={min}
        max={100}
        step={step}
        value={value}
        onChange={(e) => onChange(Number(e.target.value))}
        className="accent-foreground w-full"
      />
      <p className="text-muted-foreground text-xs">{hint}</p>
    </div>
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
  const picker = (
    <span className="flex gap-2">
      <input
        type="color"
        aria-label={label}
        value={HEX.test(value) ? value : "#000000"}
        onChange={(e) => onChange(e.target.value.toUpperCase())}
        className="bg-field size-10 shrink-0 cursor-pointer rounded-full border p-1 [&::-moz-color-swatch]:rounded-full [&::-moz-color-swatch]:border-0 [&::-webkit-color-swatch]:rounded-full [&::-webkit-color-swatch]:border-0 [&::-webkit-color-swatch-wrapper]:p-0"
      />
      <Input
        id={id}
        aria-label={label}
        value={value}
        maxLength={7}
        onChange={(e) => onChange(e.target.value)}
        className="h-10 min-h-10 w-26 rounded-xl px-3 py-1 font-mono text-sm"
        aria-invalid={!HEX.test(value)}
      />
    </span>
  )
  return (
    <div className="space-y-2">
      <div className="flex min-h-10 items-center justify-between gap-4">
        <Label htmlFor={onAuto ? undefined : id} className="font-normal">
          {label}
        </Label>
        {onAuto ? (
          <label className="text-muted-foreground flex items-center gap-2 text-xs">
            {autoLabel}
            <Switch checked={auto} onCheckedChange={onAuto} aria-label={`${label}: ${autoLabel}`} />
          </label>
        ) : (
          picker
        )}
      </div>
      {onAuto && !auto ? <div className="flex justify-end">{picker}</div> : null}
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
  hint?: string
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
      <div className="flex flex-wrap items-center gap-3">
        <div className={`bg-background flex h-16 shrink-0 items-center justify-center overflow-hidden rounded-xl ${kind === "strip" ? "w-40" : "w-20"}`}>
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
            <Button type="button" variant="outline" size="sm" disabled={mutation.isPending} onClick={() => void run(null)}>
              <Trash2 /> {t("wallet.design.remove")}
            </Button>
          ) : null}
        </div>
      </div>
      {hint ? <p className="text-muted-foreground text-xs">{hint}</p> : null}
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
    <div className="h-full rounded-3xl bg-white p-6 text-black shadow-[0_16px_40px_#0002]">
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
