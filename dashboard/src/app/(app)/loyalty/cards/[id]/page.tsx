"use client"

import { use, useState } from "react"
import Link from "next/link"
import { ArrowLeft, Ban, CircleCheck, Mail, SlidersHorizontal } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { ReasonDialog } from "@/components/common/reason-dialog"
import { RequirePermission } from "@/components/layout/auth-guard"
import { loyaltyAmount } from "@/components/loyalty/units"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { errorMessage, newIdempotencyKey } from "@/lib/api/client"
import { useAdjustCard, useCardStatus, useLoyaltyCard, useSendCardLink } from "@/lib/api/loyalty"
import type { LoyaltyCard, LoyaltyEvent } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatDate, formatDateTime } from "@/lib/format"
import { useT, type Translate } from "@/lib/i18n"
import { formatMoney } from "@/lib/money"
import { parseSignedAmount } from "@/lib/signed-amount"

function eventLabel(t: Translate, e: LoyaltyEvent, currency: string): string {
  switch (e.type) {
    case "welcome":
      return t("loyalty.card.event.welcome")
    case "redeem":
      return t("loyalty.card.event.redeem", { name: e.reward_name ?? "—" })
    case "adjust":
      return e.note ? `${t("loyalty.card.event.adjust")}: ${e.note}` : t("loyalty.card.event.adjust")
    default:
      return e.spend !== null
        ? `${t("loyalty.card.event.earn")} · ${t("loyalty.card.spend", { amount: formatMoney(e.spend, currency) })}`
        : t("loyalty.card.event.earn")
  }
}

function Progress({ card }: { card: LoyaltyCard }) {
  const t = useT()
  const required = card.program?.stamps_required ?? 0
  if (card.program?.type !== "stamps" || required < 1) {
    return <p className="text-3xl font-semibold tabular-nums">{loyaltyAmount(t, card.program?.type, card.balance)}</p>
  }
  const filled = Math.min(card.balance, required)
  return (
    <div className="space-y-2">
      <p className="text-3xl font-semibold tabular-nums">{t("loyalty.card.progress", { count: card.balance, required })}</p>
      <div className="flex flex-wrap gap-1.5" aria-hidden>
        {Array.from({ length: required }).map((_, i) => (
          <span
            key={i}
            className="size-5 rounded-full border-2"
            style={i < filled ? { background: card.program?.color, borderColor: card.program?.color } : { borderColor: card.program?.color }}
          />
        ))}
      </div>
    </div>
  )
}

function CardContentView({ id }: { id: string }) {
  const t = useT()
  const { can, user } = useAuth()
  const confirm = useConfirm()
  const currency = user?.restaurant?.currency ?? "EUR"
  const { data, isLoading, error, refetch } = useLoyaltyCard(id)
  const adjust = useAdjustCard()
  const status = useCardStatus()
  const sendLink = useSendCardLink()
  const [adjusting, setAdjusting] = useState(false)
  const [amount, setAmount] = useState("")
  const [adjustKey, setAdjustKey] = useState("")
  const [blocking, setBlocking] = useState(false)
  const manage = can("loyalty.manage")

  if (isLoading) return <Skeleton className="h-96 w-full rounded-2xl" />
  if (error || !data) return <QueryError error={error} onRetry={() => void refetch()} />

  const card = data.data
  const type = card.program?.type
  const name = card.customer?.full_name || card.customer?.email || card.number
  const amountNumber = parseSignedAmount(amount)
  const blocked = card.status === "blocked"

  return (
    <div className="mx-auto max-w-4xl space-y-6">
      <Button asChild variant="ghost" size="sm" className="-ml-2">
        <Link href="/loyalty">
          <ArrowLeft /> {t("nav.loyalty")}
        </Link>
      </Button>
      <PageHeader
        title={name}
        description={`${t("loyalty.card.title", { number: card.number })} · ${card.program?.name ?? ""}`}
        actions={
          manage ? (
            <div className="flex flex-wrap gap-2">
              {card.customer?.email ? (
                <Button
                  variant="outline"
                  disabled={sendLink.isPending}
                  onClick={async () => {
                    const ok = await confirm({
                      title: t("loyalty.card.sendLinkTitle", { name }),
                      description: t("loyalty.card.sendLinkBody"),
                      confirmLabel: t("loyalty.card.sendLink"),
                    })
                    if (!ok) return
                    try {
                      await sendLink.mutateAsync(card.id)
                      toast.success(t("loyalty.card.linkSent"))
                    } catch (err) {
                      toast.error(errorMessage(err))
                    }
                  }}
                >
                  <Mail /> {t("loyalty.card.sendLink")}
                </Button>
              ) : null}
              {!blocked ? (
                <Button variant="outline" onClick={() => (setAmount(""), setAdjustKey(newIdempotencyKey()), setAdjusting(true))}>
                  <SlidersHorizontal /> {t("loyalty.card.adjust")}
                </Button>
              ) : null}
              <Button variant={blocked ? "default" : "outline"} onClick={() => setBlocking(true)}>
                {blocked ? <CircleCheck /> : <Ban />} {t(blocked ? "loyalty.card.unblock" : "loyalty.card.block")}
              </Button>
            </div>
          ) : null
        }
      />

      {blocked ? <p className="bg-destructive/10 text-destructive rounded-xl px-4 py-3 text-sm">{t("loyalty.card.blockedBanner")}</p> : null}

      <div className="grid gap-4 md:grid-cols-[2fr_1fr]">
        <Card>
          <CardContent className="space-y-5 pt-6">
            <Progress card={card} />
            <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
              <Stat label={t("loyalty.card.visits")} value={String(card.visits)} />
              <Stat label={t("loyalty.card.lifetime")} value={loyaltyAmount(t, type, card.lifetime_earned)} />
              <Stat label={t("loyalty.card.redeemed")} value={String(card.rewards_redeemed)} />
              <Stat label={t("loyalty.card.lastVisit")} value={card.last_visit_at ? formatDate(card.last_visit_at) : "—"} />
              <Stat label={t("loyalty.card.since")} value={formatDate(card.created_at)} />
              {card.birthday ? <Stat label={t("loyalty.card.birthday")} value={formatDate(card.birthday)} /> : null}
            </dl>
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>{t("loyalty.card.guest")}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            <p className="font-medium">{card.customer?.full_name || "—"}</p>
            {card.customer?.email ? <p className="text-muted-foreground break-all">{card.customer.email}</p> : null}
            {card.customer?.phone ? <p className="text-muted-foreground">{card.customer.phone}</p> : null}
            {card.customer && can("customers.view") ? (
              <Link href={`/customers/${card.customer.id}`} className="text-primary inline-block pt-2 text-xs hover:underline">
                {t("nav.customers")} →
              </Link>
            ) : null}
          </CardContent>
        </Card>
      </div>

      {card.available_rewards?.length ? (
        <Card>
          <CardHeader>
            <CardTitle>{t("loyalty.card.rewards")}</CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="divide-y rounded-xl border">
              {card.available_rewards.map((r) => (
                <li key={r.id} className="flex items-center justify-between gap-3 px-3 py-2.5 text-sm">
                  <span className="min-w-0 truncate font-medium">{r.name}</span>
                  <span className="text-muted-foreground shrink-0 text-xs">{loyaltyAmount(t, type, r.cost)}</span>
                  {r.affordable ? (
                    <Badge>{t("loyalty.card.ready")}</Badge>
                  ) : (
                    <Badge variant="outline">{t("loyalty.card.missing", { missing: loyaltyAmount(t, type, r.cost - card.balance) })}</Badge>
                  )}
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      ) : null}

      <Card>
        <CardHeader>
          <CardTitle>{t("loyalty.card.history")}</CardTitle>
        </CardHeader>
        <CardContent className="p-0">
          {data.events.length ? (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="pl-6">{t("loyalty.card.col.when")}</TableHead>
                  <TableHead>{t("loyalty.card.col.what")}</TableHead>
                  <TableHead className="text-right">{t("loyalty.card.col.change")}</TableHead>
                  <TableHead className="hidden text-right sm:table-cell">{t("loyalty.card.col.after")}</TableHead>
                  <TableHead className="hidden pr-6 md:table-cell">{t("loyalty.card.col.by")}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {data.events.map((e) => (
                  <TableRow key={e.id}>
                    <TableCell className="text-muted-foreground pl-6 whitespace-nowrap">{formatDateTime(e.created_at)}</TableCell>
                    <TableCell className="max-w-xs truncate">{eventLabel(t, e, currency)}</TableCell>
                    <TableCell
                      className={
                        e.amount < 0 ? "tabular text-right text-red-600 dark:text-red-400" : "tabular text-right text-emerald-700 dark:text-emerald-400"
                      }
                    >
                      {e.amount > 0 ? `+${e.amount}` : e.amount}
                    </TableCell>
                    <TableCell className="tabular hidden text-right sm:table-cell">{e.balance_after}</TableCell>
                    <TableCell className="text-muted-foreground hidden pr-6 md:table-cell">{e.user?.name ?? "—"}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          ) : (
            <p className="text-muted-foreground px-6 pb-6 text-sm">{t("loyalty.card.historyEmpty")}</p>
          )}
        </CardContent>
      </Card>

      <ReasonDialog
        open={adjusting}
        onOpenChange={setAdjusting}
        title={t("loyalty.card.adjustTitle", { number: card.number })}
        confirmLabel={t("loyalty.card.adjust")}
        reasonLabel={t("loyalty.card.adjustReason")}
        pending={adjust.isPending}
        confirmDisabled={amountNumber === null}
        onConfirm={async (reason) => {
          if (amountNumber === null) return
          try {
            await adjust.mutateAsync({ id: card.id, amount: amountNumber, reason, idempotencyKey: adjustKey })
            toast.success(t("loyalty.card.adjusted"))
            setAdjusting(false)
          } catch (err) {
            toast.error(errorMessage(err))
          }
        }}
      >
        <div className="space-y-1.5">
          <Label htmlFor="adjust-amount">{t("loyalty.card.adjustAmount")}</Label>
          <Input id="adjust-amount" value={amount} onChange={(e) => setAmount(e.target.value)} placeholder="+1 / -1" autoFocus />
          <p className="text-muted-foreground text-xs">{t("loyalty.card.adjustHint")}</p>
        </div>
      </ReasonDialog>

      <ReasonDialog
        open={blocking}
        onOpenChange={setBlocking}
        title={t(blocked ? "loyalty.card.unblockTitle" : "loyalty.card.blockTitle", { number: card.number })}
        description={blocked ? undefined : t("loyalty.card.blockBody")}
        confirmLabel={t(blocked ? "loyalty.card.unblock" : "loyalty.card.block")}
        destructive={!blocked}
        reasonRequired={false}
        pending={status.isPending}
        onConfirm={async (reason) => {
          try {
            await status.mutateAsync({ id: card.id, block: !blocked, reason: reason.trim() || undefined })
            toast.success(t(blocked ? "loyalty.card.unblocked" : "loyalty.card.blocked"))
            setBlocking(false)
          } catch (err) {
            toast.error(errorMessage(err))
          }
        }}
      />
    </div>
  )
}

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-muted-foreground text-xs">{label}</dt>
      <dd className="font-medium tabular-nums">{value}</dd>
    </div>
  )
}

export default function LoyaltyCardPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params)
  return (
    <RequirePermission permission="loyalty.view">
      <CardContentView id={id} />
    </RequirePermission>
  )
}
