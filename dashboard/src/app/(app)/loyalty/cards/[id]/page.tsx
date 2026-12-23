"use client"

import { use, useState } from "react"
import Link from "next/link"
import { ChevronRight, Gift, Lock, LockOpen, Mail, SlidersHorizontal, Star } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { BackLink, PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { ReasonDialog } from "@/components/common/reason-dialog"
import { Avatar } from "@/components/design/avatar"
import { Panel } from "@/components/design/panel"
import { IconChip, Tag } from "@/components/design/tag"
import { RequirePermission } from "@/components/layout/auth-guard"
import { GuestPass } from "@/components/loyalty/card-booking"
import { loyaltyAmount } from "@/components/loyalty/units"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { errorMessage, newIdempotencyKey } from "@/lib/api/client"
import { useAdjustCard, useCardStatus, useLoyaltyCard, useSendCardLink } from "@/lib/api/loyalty"
import type { LoyaltyEvent } from "@/lib/api/types"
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
        ? `${t("loyalty.card.event.earn")}, ${t("loyalty.card.spend", { amount: formatMoney(e.spend, currency) })}`
        : t("loyalty.card.event.earn")
  }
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
    <div className="space-y-6">
      <PageHeader
        back={<BackLink href="/loyalty">{t("nav.loyalty")}</BackLink>}
        title={
          <span className="flex min-w-0 items-center gap-4">
            <Avatar name={name} seed={card.customer?.id} className="size-12 text-sm" />
            <span className="min-w-0">{name}</span>
          </span>
        }
        description={`${t("loyalty.card.title", { number: card.number })}, ${card.program?.name ?? ""}`}
        actions={
          manage ? (
            <>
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
                {blocked ? <LockOpen /> : <Lock />} {t(blocked ? "loyalty.card.unblock" : "loyalty.card.block")}
              </Button>
            </>
          ) : null
        }
      />

      {blocked ? <p className="bg-destructive/10 text-red-ink rounded-2xl px-4 py-3">{t("loyalty.card.blockedBanner")}</p> : null}

      <div className="gx-grid">
        <div className="gx-c5 gx-w grid content-start gap-4">
          <GuestPass card={card} />
          <Panel title={t("loyalty.card.guest")}>
            <div className="mt-4">
              <p className="font-medium">{card.customer?.full_name || "–"}</p>
              {card.customer?.email ? <p className="text-muted-foreground break-all">{card.customer.email}</p> : null}
              {card.customer?.phone ? <p className="text-muted-foreground">{card.customer.phone}</p> : null}
              {card.customer && can("customers.view") ? (
                <Button asChild variant="outline" size="sm" className="mt-4">
                  <Link href={`/customers/${card.customer.id}`}>
                    {t("nav.customers")} <ChevronRight />
                  </Link>
                </Button>
              ) : null}
            </div>
          </Panel>
        </div>
        <div className="gx-c7 gx-w grid content-start gap-4">
          <Panel
            order={1}
            title={
              type === "stamps" && card.program?.stamps_required
                ? t("loyalty.card.progress", { count: card.balance, required: card.program.stamps_required })
                : loyaltyAmount(t, type, card.balance)
            }
            description={t("loyalty.col.balance")}
          >
            <dl className="mt-4 grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-3">
              <Stat label={t("loyalty.card.visits")} value={String(card.visits)} />
              <Stat label={t("loyalty.card.lifetime")} value={loyaltyAmount(t, type, card.lifetime_earned)} />
              <Stat label={t("loyalty.card.redeemed")} value={String(card.rewards_redeemed)} />
              <Stat label={t("loyalty.card.lastVisit")} value={card.last_visit_at ? formatDate(card.last_visit_at) : "–"} />
              <Stat label={t("loyalty.card.since")} value={formatDate(card.created_at)} />
              {card.birthday ? <Stat label={t("loyalty.card.birthday")} value={formatDate(card.birthday)} /> : null}
            </dl>
          </Panel>

          {card.available_rewards?.length ? (
            <Panel order={2} title={t("loyalty.card.rewards")}>
              <ul className="mt-2">
                {card.available_rewards.map((r) => (
                  <li key={r.id} className="gx-line flex items-center gap-4 py-3">
                    <IconChip tone={r.affordable ? "grn" : "dim"}>
                      <Gift className="size-5" aria-hidden />
                    </IconChip>
                    <div className="min-w-0 flex-1">
                      <p className="truncate font-medium">{r.name}</p>
                      <p className="text-muted-foreground text-xs">{loyaltyAmount(t, type, r.cost)}</p>
                    </div>
                    {r.affordable ? (
                      <Tag tone="grn">{t("loyalty.card.ready")}</Tag>
                    ) : (
                      <Tag tone="dim">{t("loyalty.card.missing", { missing: loyaltyAmount(t, type, r.cost - card.balance) })}</Tag>
                    )}
                  </li>
                ))}
              </ul>
            </Panel>
          ) : null}

          <Panel order={3} title={t("loyalty.card.history")}>
            {data.events.length ? (
              <ul className="mt-2">
                {data.events.map((e) => (
                  <li key={e.id} className="gx-line flex items-center gap-4 py-3">
                    <IconChip tone={e.type === "redeem" ? "vio" : e.type === "adjust" ? "amber" : "pri"}>
                      {e.type === "redeem" ? (
                        <Gift className="size-5" />
                      ) : e.type === "adjust" ? (
                        <SlidersHorizontal className="size-5" />
                      ) : (
                        <Star className="size-5" />
                      )}
                    </IconChip>
                    <div className="min-w-0 flex-1">
                      <p className="font-medium [overflow-wrap:anywhere]">{eventLabel(t, e, currency)}</p>
                      <p className="text-muted-foreground text-xs">{[formatDateTime(e.created_at), e.user?.name].filter(Boolean).join(", ")}</p>
                    </div>
                    <p className="tabular shrink-0 text-right">
                      <span className={e.amount > 0 ? "text-grn font-medium" : "font-medium"}>{e.amount > 0 ? `+${e.amount}` : `−${Math.abs(e.amount)}`}</span>
                      <span className="text-muted-foreground block text-xs">
                        {t("loyalty.card.col.after")} {e.balance_after}
                      </span>
                    </p>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-muted-foreground py-6">{t("loyalty.card.historyEmpty")}</p>
            )}
          </Panel>
        </div>
      </div>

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
      <dd className="tabular text-lg font-semibold">{value}</dd>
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
