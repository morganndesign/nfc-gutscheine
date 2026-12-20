"use client"

import { use, useEffect, useState } from "react"
import { useRouter } from "next/navigation"
import { Gift, MailCheck, Star } from "lucide-react"
import { Card, CardContent } from "@/components/ui/card"
import { Skeleton } from "@/components/ui/skeleton"
import { JoinForm } from "@/components/loyalty/join-form"
import { loyaltyAmount } from "@/components/loyalty/units"
import { api } from "@/lib/api/client"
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
  const [linkSent, setLinkSent] = useState(false)

  useEffect(() => {
    api<{ data: PublicLoyaltyProgram }>(`/loyalty-join/${encodeURIComponent(code)}`)
      .then((r) => (r.data.join_open ? setProgram(r.data) : (setProgram(r.data), setClosed(true))))
      .catch(() => setClosed(true))
  }, [code])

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
          <JoinForm
            program={program}
            submitLabel={t("loyalty.join.submit")}
            icon={<Star />}
            onSubmit={async (body) => {
              const r = await api<{ data: { status: "created"; token: string } | { status: "link_sent" } }>(`/loyalty-join/${encodeURIComponent(code)}`, {
                method: "POST",
                body,
              })
              if (r.data.status === "created") router.replace(`/l/card#t=${encodeURIComponent(r.data.token)}`)
              else setLinkSent(true)
            }}
          />
        </CardContent>
      </Card>
    </LoyaltyFrame>
  )
}
