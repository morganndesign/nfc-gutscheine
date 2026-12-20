"use client"

import { useState } from "react"
import { Check, Copy, Share2 } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { useT } from "@/lib/i18n"

/**
 * The gift link of a voucher that can go to Wallet (decision 2026-12-20): staff copy it or share it (WhatsApp,
 * Messages …) for the buyer to send on. Whoever has it can add the voucher to Wallet or pay with it: like cash.
 */
export function GiftLinkShare({ url, restaurant }: { url: string; restaurant?: string }) {
  const t = useT()
  const [copied, setCopied] = useState(false)
  const canShare = typeof navigator !== "undefined" && typeof navigator.share === "function"

  return (
    <div className="space-y-2 rounded-2xl border p-4">
      <Label htmlFor="gift-link" className="text-sm font-medium">
        {t("gift.link.title")}
      </Label>
      <p className="text-muted-foreground text-xs">{t("gift.link.hint")}</p>
      <div className="flex gap-2">
        <Input id="gift-link" readOnly value={url} className="font-mono text-xs" onFocus={(e) => e.currentTarget.select()} />
        <Button
          type="button"
          variant="outline"
          aria-label={t("gift.link.copy")}
          onClick={async () => {
            await navigator.clipboard?.writeText(url)
            setCopied(true)
            setTimeout(() => setCopied(false), 2000)
          }}
        >
          {copied ? <Check /> : <Copy />}
        </Button>
        {canShare ? (
          <Button
            type="button"
            variant="outline"
            aria-label={t("gift.link.share")}
            onClick={() => void navigator.share({ title: t("gift.link.shareTitle", { restaurant: restaurant ?? "" }), url }).catch(() => undefined)}
          >
            <Share2 />
          </Button>
        ) : null}
      </div>
    </div>
  )
}

/** Tomorrow-or-later day limits for "send on" (local dates, YYYY-MM-DD). */
function day(offset: number): string {
  const d = new Date()
  d.setDate(d.getDate() + offset)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`
}

export interface GiftSend {
  email: string
  sendOn: string
  from: string
}

/** "Send it to the recipient by e-mail": their address, the day (empty: at once) and, optionally, who it is from. */
export function GiftSendFields({ value, onChange, showFrom = true }: { value: GiftSend; onChange: (v: GiftSend) => void; showFrom?: boolean }) {
  const t = useT()
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <div className="space-y-2 sm:col-span-2">
        <Label htmlFor="gift-email">{t("gift.send.email")}</Label>
        <Input
          id="gift-email"
          type="email"
          autoComplete="off"
          maxLength={191}
          value={value.email}
          onChange={(e) => onChange({ ...value, email: e.target.value })}
          aria-describedby="gift-email-hint"
        />
        <p id="gift-email-hint" className="text-muted-foreground text-xs">
          {t("gift.send.emailHint")}
        </p>
      </div>
      <div className="space-y-2">
        <Label htmlFor="gift-send-on">{t("gift.send.on")}</Label>
        <Input
          id="gift-send-on"
          type="date"
          min={day(0)}
          max={day(364)}
          value={value.sendOn}
          disabled={!value.email.trim()}
          onChange={(e) => onChange({ ...value, sendOn: e.target.value })}
          aria-describedby="gift-send-on-hint"
        />
        <p id="gift-send-on-hint" className="text-muted-foreground text-xs">
          {t("gift.send.onHint")}
        </p>
      </div>
      {showFrom ? (
        <div className="space-y-2">
          <Label htmlFor="gift-from">{t("gift.send.from")}</Label>
          <Input
            id="gift-from"
            maxLength={120}
            value={value.from}
            disabled={!value.email.trim()}
            onChange={(e) => onChange({ ...value, from: e.target.value })}
          />
        </div>
      ) : null}
    </div>
  )
}

export const validGiftEmail = (v: GiftSend) => v.email.trim() === "" || /^\S+@\S+\.\S+$/.test(v.email.trim())
