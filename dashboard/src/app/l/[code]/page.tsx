"use client"

import { use, useEffect, useState } from "react"
import { useRouter } from "next/navigation"
import { Gift, Loader2, MailCheck, Star } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Card, CardContent } from "@/components/ui/card"
import { Checkbox } from "@/components/ui/checkbox"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { BirthdayPicker } from "@/components/loyalty/birthday-picker"
import { loyaltyAmount } from "@/components/loyalty/units"
import { ApiError, api, errorMessage } from "@/lib/api/client"
import type { PublicLoyaltyProgram } from "@/lib/api/types"
import { useI18n } from "@/lib/i18n"
import { LoyaltyFrame } from "../loyalty-frame"

/**
 * A program's public sign-up page (from the QR on the table): the guest gives a name and an e-mail and gets their
 * card at once. An address that already has a card only gets a new link by e-mail, so nobody can take over a card.
 */
export default function JoinPage({ params }: { params: Promise<{ code: string }> }) {
  const { code } = use(params)
  const router = useRouter()
  const { t } = useI18n()
  const [program, setProgram] = useState<PublicLoyaltyProgram | null>(null)
  const [closed, setClosed] = useState(false)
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
  const [linkSent, setLinkSent] = useState(false)

  useEffect(() => {
    api<{ data: PublicLoyaltyProgram }>(`/loyalty-join/${encodeURIComponent(code)}`)
      .then((r) => (r.data.join_open ? setProgram(r.data) : (setProgram(r.data), setClosed(true))))
      .catch(() => setClosed(true))
  }, [code])

  const valid = firstName.trim() !== "" && /^\S+@\S+\.\S+$/.test(email.trim()) && accepted

  if (closed) {
    return (
      <LoyaltyFrame program={program}>
        <Card>
          <CardContent className="space-y-2 py-10 text-center">
            <Star className="text-muted-foreground mx-auto size-10" aria-hidden />
            <h1 className="text-xl font-semibold">{t("loyalty.join.closedTitle")}</h1>
            <p className="text-muted-foreground text-sm">{t("loyalty.join.closedBody")}</p>
          </CardContent>
        </Card>
      </LoyaltyFrame>
    )
  }
  if (!program) {
    return (
      <LoyaltyFrame program={null}>
        <Skeleton className="h-[32rem] w-full rounded-2xl" />
      </LoyaltyFrame>
    )
  }
  if (linkSent) {
    return (
      <LoyaltyFrame program={program}>
        <Card>
          <CardContent className="space-y-2 py-10 text-center">
            <MailCheck className="text-muted-foreground mx-auto size-10" aria-hidden />
            <h1 className="text-xl font-semibold">{t("loyalty.join.linkSentTitle")}</h1>
            <p className="text-muted-foreground text-sm">{t("loyalty.join.linkSentBody")}</p>
          </CardContent>
        </Card>
      </LoyaltyFrame>
    )
  }

  return (
    <LoyaltyFrame program={program}>
      <Card className="overflow-hidden">
        <div className="px-6 pt-6 pb-2" style={{ borderTop: `6px solid ${program.color}` }}>
          <h1 className="text-2xl font-semibold tracking-tight">{program.name}</h1>
          {program.description ? <p className="text-muted-foreground mt-2 text-sm whitespace-pre-line">{program.description}</p> : null}
          <p className="mt-3 text-sm">
            {program.type === "stamps"
              ? t("loyalty.join.howStamps", { count: program.stamps_required ?? 0 })
              : t("loyalty.join.howPoints", { count: loyaltyAmount(t, "points", program.points_per_unit ?? 0), currency: program.currency })}
          </p>
          {program.welcome_bonus > 0 ? (
            <p className="mt-2 text-sm font-medium">{t("loyalty.join.welcome", { bonus: loyaltyAmount(t, program.type, program.welcome_bonus) })}</p>
          ) : null}
          {program.rewards.length ? (
            <ul className="mt-4 space-y-1.5">
              {program.rewards.map((r, i) => (
                <li key={i} className="flex items-center gap-2 text-sm">
                  <Gift className="size-4 shrink-0" style={{ color: program.color }} aria-hidden />
                  <span className="flex-1">{r.name}</span>
                  <span className="text-muted-foreground text-xs">{loyaltyAmount(t, program.type, r.cost)}</span>
                </li>
              ))}
            </ul>
          ) : null}
        </div>
        <CardContent className="pt-4">
          <form method="post"
            className="space-y-4"
            onSubmit={async (e) => {
              e.preventDefault()
              if (!valid) return
              setBusy(true)
              setError(null)
              try {
                const r = await api<{ data: { status: "created"; token: string } | { status: "link_sent" } }>(`/loyalty-join/${encodeURIComponent(code)}`, {
                  method: "POST",
                  body: {
                    first_name: firstName.trim(),
                    last_name: lastName.trim() || null,
                    email: email.trim(),
                    phone: program.ask_phone ? phone.trim() || null : undefined,
                    birthday: program.ask_birthday ? birthday || null : undefined,
                    marketing_consent: marketing,
                    accept_terms: accepted,
                  },
                })
                if (r.data.status === "created") router.replace(`/l/card#t=${encodeURIComponent(r.data.token)}`)
                else setLinkSent(true)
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
              {busy ? <Loader2 className="animate-spin" /> : <Star />}
              {t("loyalty.join.submit")}
            </Button>
          </form>
        </CardContent>
      </Card>
    </LoyaltyFrame>
  )
}
