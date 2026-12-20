"use client"

import { useState, type ReactNode } from "react"
import { Loader2 } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { BirthdayPicker } from "@/components/loyalty/birthday-picker"
import { ApiError, errorMessage } from "@/lib/api/client"
import type { PublicLoyaltyProgram } from "@/lib/api/types"
import { useI18n } from "@/lib/i18n"

export interface JoinBody {
  first_name: string
  last_name: string | null
  email: string
  phone?: string | null
  birthday?: string | null
  marketing_consent: boolean
  accept_terms: boolean
}

/**
 * The guest's sign-up form (join page, gift page): name, e-mail, what the program asks for, consent to messages and
 * the program's terms, which the guest must accept themselves (GDPR).
 */
export function JoinForm({
  program,
  submitLabel,
  icon,
  onSubmit,
}: {
  program: PublicLoyaltyProgram
  submitLabel: string
  icon: ReactNode
  onSubmit: (body: JoinBody) => Promise<void>
}) {
  const { t } = useI18n()
  const [firstName, setFirstName] = useState("")
  const [lastName, setLastName] = useState("")
  const [email, setEmail] = useState("")
  const [phone, setPhone] = useState("")
  const [birthday, setBirthday] = useState("")
  const [marketing, setMarketing] = useState(false)
  const [accepted, setAccepted] = useState(false)
  const [showTerms, setShowTerms] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const valid = firstName.trim() !== "" && /^\S+@\S+\.\S+$/.test(email.trim()) && accepted

  return (
    <form method="post"
      className="space-y-4"
      onSubmit={async (e) => {
        e.preventDefault()
        if (!valid) return
        setBusy(true)
        setError(null)
        try {
          await onSubmit({
            first_name: firstName.trim(),
            last_name: lastName.trim() || null,
            email: email.trim(),
            phone: program.ask_phone ? phone.trim() || null : undefined,
            birthday: program.ask_birthday ? birthday || null : undefined,
            marketing_consent: marketing,
            accept_terms: accepted,
          })
        } catch (err) {
          setError(err instanceof ApiError && err.status === 429 ? t("loyalty.join.tooMany") : errorMessage(err, t("loyalty.join.error")))
        } finally {
          setBusy(false)
        }
      }}
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-2">
          <Label htmlFor="join-first">{t("loyalty.join.firstName")}</Label>
          <Input id="join-first" required autoComplete="given-name" maxLength={100} value={firstName} onChange={(e) => setFirstName(e.target.value)} />
        </div>
        <div className="space-y-2">
          <Label htmlFor="join-last">{t("loyalty.join.lastName")}</Label>
          <Input id="join-last" autoComplete="family-name" maxLength={100} value={lastName} onChange={(e) => setLastName(e.target.value)} />
        </div>
      </div>
      <div className="space-y-2">
        <Label htmlFor="join-email">{t("loyalty.join.email")}</Label>
        <Input
          id="join-email"
          type="email"
          required
          autoComplete="email"
          maxLength={191}
          aria-describedby="join-email-hint"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
        />
        <p id="join-email-hint" className="text-muted-foreground text-xs">
          {t("loyalty.join.emailHint")}
        </p>
      </div>
      {program.ask_phone ? (
        <div className="space-y-2">
          <Label htmlFor="join-phone">{t("loyalty.join.phone")}</Label>
          <Input id="join-phone" type="tel" autoComplete="tel" maxLength={40} value={phone} onChange={(e) => setPhone(e.target.value)} />
        </div>
      ) : null}
      {program.ask_birthday ? (
        <div className="space-y-2">
          <Label htmlFor="join-birthday">{t("loyalty.join.birthday")}</Label>
          <BirthdayPicker id="join-birthday" onChange={setBirthday} />
        </div>
      ) : null}

      <label className="flex items-start gap-3 text-sm">
        <Checkbox checked={marketing} onCheckedChange={(v) => setMarketing(v === true)} className="mt-0.5" />
        <span>{t("loyalty.join.marketing")}</span>
      </label>
      <div className="space-y-2">
        <label className="flex items-start gap-3 text-sm">
          <Checkbox checked={accepted} onCheckedChange={(v) => setAccepted(v === true)} className="mt-0.5" />
          <span>{t(program.terms ? "loyalty.join.accept" : "loyalty.join.acceptNoTerms")}</span>
        </label>
        {program.terms ? (
          showTerms ? (
            <p className="bg-muted text-muted-foreground max-h-48 overflow-y-auto rounded-lg p-3 text-xs whitespace-pre-line">{program.terms}</p>
          ) : (
            <button type="button" className="ml-7 text-xs underline" onClick={() => setShowTerms(true)}>
              {t("loyalty.join.showTerms")}
            </button>
          )
        ) : null}
      </div>

      {error ? (
        <p role="alert" className="bg-destructive/10 text-destructive rounded-lg px-3 py-2 text-sm">
          {error}
        </p>
      ) : null}
      <Button type="submit" size="lg" className="w-full text-white" style={{ background: program.color }} disabled={!valid || busy}>
        {busy ? <Loader2 className="animate-spin" /> : icon}
        {submitLabel}
      </Button>
    </form>
  )
}
