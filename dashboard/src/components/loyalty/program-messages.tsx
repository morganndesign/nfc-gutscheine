"use client"

import { useEffect, useState } from "react"
import { Cake, HeartHandshake, Loader2, LocateFixed, MapPin, Send } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { Panel } from "@/components/design/panel"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { Textarea } from "@/components/ui/textarea"
import { api, errorMessage } from "@/lib/api/client"
import { useLoyaltyMessages, useSaveProgram, useSendLoyaltyMessage } from "@/lib/api/loyalty"
import type { LoyaltyMessageAudience, LoyaltyProgram } from "@/lib/api/types"
import { formatDateTime } from "@/lib/format"
import { useT } from "@/lib/i18n"
import { cn } from "@/lib/utils"

const AUDIENCES: LoyaltyMessageAudience[] = ["all", "reward_ready", "inactive"]

/** Messages to the members: they appear on the Wallet pass with a lock-screen notification (Faza 3). */
export function ProgramMessages({ program, onWriting }: { program: LoyaltyProgram; onWriting?: (text: string) => void }) {
  const t = useT()
  const confirm = useConfirm()
  const { data, isLoading } = useLoyaltyMessages(program.id)
  const send = useSendLoyaltyMessage()
  const [audience, setAudience] = useState<LoyaltyMessageAudience>(() => {
    // Links from the hints open the page with the right guests picked (?audience=…).
    const asked = typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("audience") : null
    return AUDIENCES.find((x) => x === asked) ?? "all"
  })
  const [body, setBody] = useState("")
  const reach = data?.reach[audience]
  const valid = body.trim().length >= 3 && body.length <= 500 && (reach?.members ?? 0) > 0

  return (
    <Panel title={t("loyalty.messages.title")} description={t("loyalty.messages.hint")}>
      <div className="mt-4 space-y-6">
        <form method="post"
          className="space-y-4"
          onSubmit={async (e) => {
            e.preventDefault()
            if (!valid || !reach) return
            const ok = await confirm({
              title: t("loyalty.messages.confirmTitle", { count: reach.members }),
              description: t("loyalty.messages.confirmBody", { wallet: reach.wallet }),
              confirmLabel: t("loyalty.messages.send"),
            })
            if (!ok) return
            try {
              await send.mutateAsync({ programId: program.id, body: body.trim(), audience })
              toast.success(t("loyalty.messages.sent"))
              setBody("")
              onWriting?.("")
            } catch (err) {
              toast.error(errorMessage(err))
            }
          }}
        >
          <fieldset className="space-y-2">
            <legend className="mb-2 text-xs font-medium">{t("loyalty.messages.audience")}</legend>
            <div role="radiogroup" className="grid gap-2 sm:grid-cols-3">
              {AUDIENCES.map((a) => {
                const r = data?.reach[a]
                const active = a === audience
                return (
                  <button
                    key={a}
                    type="button"
                    role="radio"
                    aria-checked={active}
                    onClick={() => setAudience(a)}
                    className={cn(
                      "focus-visible:ring-ring/50 bg-field cursor-pointer rounded-2xl p-4 text-left transition-shadow outline-none focus-visible:ring-3",
                      active ? "shadow-[inset_0_0_0_2px_var(--foreground)]" : "shadow-[inset_0_0_0_1px_var(--border)]",
                    )}
                  >
                    <span className="block font-medium">{t(`loyalty.messages.audience.${a}`)}</span>
                    <span className="text-muted-foreground block text-xs">{r ? t("loyalty.messages.reach", { count: r.members, wallet: r.wallet }) : "…"}</span>
                  </button>
                )
              })}
            </div>
          </fieldset>
          <div className="space-y-1.5">
            <Label htmlFor="message-body">{t("loyalty.messages.body")}</Label>
            <Textarea
              id="message-body"
              value={body}
              onChange={(e) => {
                setBody(e.target.value)
                onWriting?.(e.target.value)
              }}
              maxLength={500}
              rows={3}
              placeholder={t("loyalty.messages.placeholder")}
            />
            <p className="text-muted-foreground flex justify-between gap-4 text-xs">
              <span>{t("loyalty.messages.bodyHint")}</span>
              <span className="tabular-nums">{body.length}/500</span>
            </p>
          </div>
          <Button type="submit" disabled={!valid || send.isPending}>
            {send.isPending ? <Loader2 className="animate-spin" /> : <Send />}
            {t("loyalty.messages.send")}
          </Button>
        </form>

        <div className="space-y-2">
          <h3 className="font-medium">{t("loyalty.messages.history")}</h3>
          {isLoading ? (
            <Skeleton className="h-16 w-full rounded-xl" />
          ) : data?.data.length ? (
            <ul className="border-t">
              {data.data.map((m) => (
                <li key={m.id} className="gx-line space-y-1 py-3">
                  <div className="flex flex-wrap items-center gap-2">
                    {m.kind === "birthday" ? (
                      <Badge variant="outline">
                        <Cake /> {t("loyalty.messages.birthdayBadge")}
                      </Badge>
                    ) : m.kind === "winback" ? (
                      <Badge variant="outline">
                        <HeartHandshake /> {t("loyalty.messages.winbackBadge")}
                      </Badge>
                    ) : (
                      <Badge variant="outline">{t(`loyalty.messages.audience.${m.audience}`)}</Badge>
                    )}
                    <span className="text-muted-foreground text-xs">{formatDateTime(m.created_at)}</span>
                  </div>
                  <p className="font-medium whitespace-pre-line">{m.body}</p>
                  <p className="text-muted-foreground text-xs">{t("loyalty.messages.reach", { count: m.recipients, wallet: m.wallet_devices })}</p>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-muted-foreground text-sm">{t("loyalty.messages.none")}</p>
          )}
        </div>
      </div>
    </Panel>
  )
}

/** "48.2082, 16.3738" or a Google Maps / Apple Maps link → coordinates. */
function parseCoordinates(text: string): { lat: number; lng: number } | null {
  const patterns = [/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/, /@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/, /(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/]
  for (const p of patterns) {
    const m = text.match(p)
    if (m) {
      const lat = Number(m[1])
      const lng = Number(m[2])
      if (Math.abs(lat) <= 90 && Math.abs(lng) <= 180) return { lat, lng }
    }
  }
  return null
}

/** Automatic birthday greeting, "we miss you" message and the restaurant's location on the pass. */
export function ProgramAutomation({ program, onWriting }: { program: LoyaltyProgram; onWriting?: (text: string) => void }) {
  const t = useT()
  const save = useSaveProgram()
  const [birthday, setBirthday] = useState(program.birthday_message ?? "")
  const [winback, setWinback] = useState(program.winback_message ?? "")
  const [winbackDays, setWinbackDays] = useState(String(program.winback_days ?? 30))
  const days = Number(winbackDays)
  const daysInvalid = !Number.isInteger(days) || days < 7 || days > 365
  const [where, setWhere] = useState(program.location_lat !== null && program.location_lng !== null ? `${program.location_lat}, ${program.location_lng}` : "")
  const [whereText, setWhereText] = useState(program.location_text ?? "")
  const [locating, setLocating] = useState(false)
  const [resolving, setResolving] = useState(false)
  const coords = where.trim() === "" ? null : parseCoordinates(where)
  const isLink = /^https?:\/\//i.test(where.trim())
  const whereInvalid = where.trim() !== "" && coords === null && !resolving

  // A share link from Google Maps (maps.app.goo.gl/…) only says where it points after its redirects: the server
  // follows them and turns the link into coordinates.
  useEffect(() => {
    if (coords !== null || !isLink) return
    let cancelled = false
    setResolving(true)
    const timer = setTimeout(() => {
      api<{ data: { lat: number; lng: number } }>("/loyalty/resolve-location", { method: "POST", body: { url: where.trim() } })
        .then((r) => {
          if (!cancelled) setWhere(`${r.data.lat}, ${r.data.lng}`)
        })
        .catch(() => undefined)
        .finally(() => {
          if (!cancelled) setResolving(false)
        })
    }, 400)
    return () => {
      cancelled = true
      clearTimeout(timer)
      setResolving(false)
    }
  }, [where, coords, isLink])

  return (
    <Panel title={t("loyalty.auto.title")} description={t("loyalty.auto.hint")}>
      <div className="mt-4">
        <form method="post"
          className="space-y-6"
          onSubmit={async (e) => {
            e.preventDefault()
            if (whereInvalid || resolving || daysInvalid) return
            try {
              await save.mutateAsync({
                id: program.id,
                input: {
                  birthday_message: birthday.trim() || null,
                  winback_message: winback.trim() || null,
                  winback_days: days,
                  location_lat: coords?.lat ?? null,
                  location_lng: coords?.lng ?? null,
                  location_text: coords ? whereText.trim() || null : null,
                },
              })
              toast.success(t("loyalty.auto.saved"))
            } catch (err) {
              toast.error(errorMessage(err))
            }
          }}
        >
          <div className="space-y-1.5">
            <Label htmlFor="birthday-message" className="flex items-center gap-2">
              <Cake className="size-4" aria-hidden /> {t("loyalty.auto.birthday")}
            </Label>
            <Textarea
              id="birthday-message"
              value={birthday}
              onFocus={() => onWriting?.(birthday)}
              onChange={(e) => {
                setBirthday(e.target.value)
                onWriting?.(e.target.value)
              }}
              maxLength={300}
              rows={2}
              placeholder={t("loyalty.auto.birthdayPlaceholder", { name: "{name}" })}
            />
            <p className="text-muted-foreground text-xs">{t("loyalty.auto.birthdayHint", { name: "{name}" })}</p>
            {!program.ask_birthday && birthday.trim() !== "" ? (
              <p className="text-amber rounded-lg bg-[color-mix(in_srgb,var(--amber)_12%,var(--card))] px-3 py-2 text-xs">{t("loyalty.auto.askBirthdayOff")}</p>
            ) : null}
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="winback-message" className="flex items-center gap-2">
              <HeartHandshake className="size-4" aria-hidden /> {t("loyalty.auto.winback")}
            </Label>
            <Textarea
              id="winback-message"
              value={winback}
              onFocus={() => onWriting?.(winback)}
              onChange={(e) => {
                setWinback(e.target.value)
                onWriting?.(e.target.value)
              }}
              maxLength={300}
              rows={2}
              placeholder={t("loyalty.auto.winbackPlaceholder", { name: "{name}" })}
            />
            <p className="text-muted-foreground text-xs">{t("loyalty.auto.winbackHint", { name: "{name}" })}</p>
            <div className="flex flex-wrap items-center gap-3 pt-1">
              <Label htmlFor="winback-days" className="text-sm font-normal">
                {t("loyalty.auto.winbackDays")}
              </Label>
              <Input
                id="winback-days"
                type="number"
                inputMode="numeric"
                min={7}
                max={365}
                value={winbackDays}
                onChange={(e) => setWinbackDays(e.target.value)}
                aria-invalid={daysInvalid}
                className="w-24"
              />
            </div>
            <p className={cn("text-xs", daysInvalid ? "text-destructive" : "text-muted-foreground")}>{t("loyalty.auto.winbackDaysHint")}</p>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="location" className="flex items-center gap-2">
              <MapPin className="size-4" aria-hidden /> {t("loyalty.auto.location")}
            </Label>
            <div className="flex gap-2">
              <Input
                id="location"
                value={where}
                onChange={(e) => setWhere(e.target.value)}
                placeholder={t("loyalty.auto.locationPlaceholder")}
                aria-invalid={whereInvalid}
              />
              <Button
                type="button"
                variant="outline"
                disabled={locating || typeof navigator === "undefined" || !("geolocation" in navigator)}
                onClick={() => {
                  setLocating(true)
                  navigator.geolocation.getCurrentPosition(
                    (pos) => {
                      setWhere(`${pos.coords.latitude.toFixed(6)}, ${pos.coords.longitude.toFixed(6)}`)
                      setLocating(false)
                    },
                    () => {
                      toast.error(t("loyalty.auto.locateFailed"))
                      setLocating(false)
                    },
                    { enableHighAccuracy: true, timeout: 15000 },
                  )
                }}
              >
                {locating ? <Loader2 className="animate-spin" /> : <LocateFixed />}
                <span className="hidden sm:inline">{t("loyalty.auto.locateMe")}</span>
              </Button>
            </div>
            <p className={cn("text-xs", whereInvalid ? "text-destructive" : "text-muted-foreground")}>
              {resolving ? t("loyalty.auto.locationResolving") : whereInvalid ? t("loyalty.auto.locationInvalid") : t("loyalty.auto.locationHint")}
            </p>
            {coords ? (
              <div className="space-y-1.5 pt-2">
                <Label htmlFor="location-text">{t("loyalty.auto.locationText")}</Label>
                <Input
                  id="location-text"
                  value={whereText}
                  onFocus={() => onWriting?.(whereText)}
                  onChange={(e) => {
                    setWhereText(e.target.value)
                    onWriting?.(e.target.value)
                  }}
                  maxLength={120}
                  placeholder={t("loyalty.auto.locationTextPlaceholder", { name: program.name })}
                />
              </div>
            ) : null}
          </div>

          <Button type="submit" disabled={whereInvalid || resolving || daysInvalid || save.isPending}>
            {save.isPending ? <Loader2 className="animate-spin" /> : null}
            {t("common.save")}
          </Button>
        </form>
      </div>
    </Panel>
  )
}
