"use client"

import { useState, type CSSProperties } from "react"
import Link from "next/link"
import { ChevronRight, Plus, Star, UserPlus, Users } from "lucide-react"
import { toast } from "sonner"
import { EmptyState } from "@/components/common/empty-state"
import { ListLoading } from "@/components/common/list-loading"
import { PageHeader } from "@/components/common/page-header"
import { PaginationBar } from "@/components/common/pagination-bar"
import { QueryError } from "@/components/common/query-error"
import { SearchField } from "@/components/common/search-field"
import { Segmented } from "@/components/common/segmented"
import { Avatar } from "@/components/design/avatar"
import { ShareBar, Stair } from "@/components/design/charts"
import { guestNames } from "@/components/design/names"
import { Hint, Panel } from "@/components/design/panel"
import { Tag } from "@/components/design/tag"
import { tilt } from "@/components/design/tilt"
import { RequirePermission } from "@/components/layout/auth-guard"
import { EnrollDialog } from "@/components/loyalty/enroll-dialog"
import { loyaltyAmount } from "@/components/loyalty/units"
import { useProgramLook, WalletPass } from "@/components/loyalty/wallet-pass"
import { Button } from "@/components/ui/button"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { useDebounce } from "@/hooks/use-debounce"
import { errorMessage } from "@/lib/api/client"
import { useLoyaltyInsights } from "@/lib/api/insights"
import { useLoyaltyCards, useLoyaltyPrograms, useOneCardSetting } from "@/lib/api/loyalty"
import type { LoyaltyCard, LoyaltyInsights, LoyaltyProgram, LoyaltyProgramType } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatNumber, formatRelative } from "@/lib/format"
import { formatMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"

const ALL = "all"

/** One card for everything (trial, decision 2026-12-18): the owner's switch. Off, cards work exactly as before. */
function OneCardSwitch() {
  const t = useT()
  const { user } = useAuth()
  const setting = useOneCardSetting()
  const on = !!user?.restaurant?.settings?.one_card
  return (
    <section className="gx-card gx-in flex items-center gap-4" aria-labelledby="one-card-title">
      <div className="min-w-0 flex-1 space-y-1">
        <h2 id="one-card-title" className="text-base font-semibold tracking-[-0.01em]">
          {t("onecard.setting.title")}
        </h2>
        <p className="text-muted-foreground text-xs">{t("onecard.setting.text")}</p>
      </div>
      <Switch
        checked={on}
        disabled={setting.isPending}
        aria-label={t("onecard.setting.label")}
        onCheckedChange={async (value) => {
          try {
            await setting.mutateAsync(value)
            toast.success(t(value ? "onecard.setting.on" : "onecard.setting.off"))
          } catch (err) {
            toast.error(errorMessage(err))
          }
        }}
      />
    </section>
  )
}

/** A program as its Wallet card, filled as far as its guests are on average. */
function ProgramCard({ program, stats, order }: { program: LoyaltyProgram; stats?: LoyaltyInsights["programs"][number]; order: number }) {
  const t = useT()
  const { user } = useAuth()
  const look = useProgramLook(program)
  const archived = program.status === "archived"
  const average = Math.round(stats?.average ?? 0)
  const balance = program.type === "stamps" ? Math.min(program.stamps_required ?? 0, average) : average
  const reward = program.rewards.find((r) => r.active) ?? program.rewards[0]
  const missing = Math.max(0, (reward?.cost ?? 0) - balance)
  return (
    <Link
      href={`/loyalty/programs/${program.id}`}
      className="gx-card gx-in focus-visible:ring-ring/50 flex flex-col outline-none focus-visible:ring-3"
      style={{ "--n": order, opacity: archived ? 0.6 : undefined } as CSSProperties}
      aria-label={program.name}
      {...tilt}
    >
      <div className="gx-flip">
        <div>
          <WalletPass
            look={look}
            type={program.type}
            balance={balance}
            required={program.stamps_required}
            fields={[
              { label: t("wallet.design.member"), value: t("insights.pass.guests", { count: stats?.members ?? 0 }) },
              reward
                ? {
                    label: missing > 0 ? t("wallet.design.nextReward", { count: loyaltyAmount(t, program.type, missing) }) : t("insights.pass.ready"),
                    value: reward.name,
                  }
                : { label: t("loyalty.program.rewards"), value: "–" },
              { label: t("insights.pass.standing"), value: t("insights.pass.average") },
              { label: t("insights.pass.program"), value: program.name },
            ]}
          />
        </div>
      </div>
      <p className="mt-4 flex flex-wrap justify-between gap-x-4">
        <span className="text-muted-foreground">
          {t(archived ? "loyalty.archived" : program.join_enabled ? "insights.members.joinOpen" : "loyalty.joinOff")}
        </span>
        {!archived && stats?.reward_ready ? <span className="text-grn font-medium">{t("insights.members.ready", { count: stats.reward_ready })}</span> : null}
      </p>
      <p className="text-muted-foreground text-xs">
        {program.type === "stamps"
          ? t("loyalty.stampsRule", { count: program.stamps_required ?? 0 })
          : t("loyalty.pointsRule", { count: program.points_per_unit ?? 0, currency: user?.restaurant?.currency ?? "EUR" })}
      </p>
    </Link>
  )
}

const STEPS = ["insights.members.fill0", "insights.members.fill1", "insights.members.fill2", "insights.members.fill3", "insights.members.fill4"] as const

/** How full the stamp cards are, and which rewards wait for their guests. */
function LoyaltyCharts({ data, messageProgram }: { data: LoyaltyInsights; messageProgram?: string }) {
  const t = useT()
  const total = data.fill.reduce((a, b) => a + b, 0)
  return (
    <div className="gx-grid">
      <Panel
        className="gx-c8 gx-w"
        order={3}
        title={t("insights.members.fill", { count: (data.fill[3] ?? 0) + (data.fill[4] ?? 0), total })}
        description={t("insights.members.fillText")}
      >
        <Stair
          tone="vio"
          active={4}
          steps={STEPS.map((key, i) => ({
            key,
            label: t(key),
            value: data.fill[i] ?? 0,
            note: `${Math.round(((data.fill[i] ?? 0) / Math.max(1, total)) * 100)} %`,
            tip: `${t(key)}: ${t("insights.members.fillTip", { count: data.fill[i] ?? 0 })}`,
          }))}
        />
      </Panel>
      <Hint
        className="gx-c4 gx-w"
        look="green"
        kind={t("insights.hint")}
        number={formatNumber(data.ready.count)}
        title={t("insights.members.waiting", { count: data.ready.count })}
        text={[data.ready.names.length ? `${guestNames(t, data.ready)}.` : "", t("insights.members.collected", { count: data.rewards })]
          .filter(Boolean)
          .join(" ")}
      >
        {messageProgram && data.ready.count > 0 ? (
          <Button asChild variant="outline">
            <Link href={`/loyalty/programs/${messageProgram}?tab=messages&audience=reward_ready`}>{t("insights.writeMessage")}</Link>
          </Button>
        ) : null}
      </Hint>
    </div>
  )
}

function ProgressLine({
  name,
  type,
  balance,
  required,
  tone,
}: {
  name: string
  type?: LoyaltyProgramType
  balance: number
  required: number | null
  tone: "pri" | "vio"
}) {
  const t = useT()
  const stamps = type === "stamps" && !!required
  const full = stamps && balance >= required
  return (
    <div>
      <p className="flex justify-between gap-4">
        <span className="truncate">{name}</span>
        <span className={full ? "text-grn shrink-0" : "tabular text-muted-foreground shrink-0"}>
          {full ? t("insights.members.rewardReady") : stamps ? t("loyalty.card.progress", { count: balance, required }) : loyaltyAmount(t, type, balance)}
        </span>
      </p>
      {stamps ? <ShareBar share={Math.min(1, balance / required)} tone={tone} hatched /> : null}
    </div>
  )
}

function MemberRow({ card: c, currency, oneCard, toneOf }: { card: LoyaltyCard; currency: string; oneCard: boolean; toneOf: (name: string) => "pri" | "vio" }) {
  const t = useT()
  const name = c.customer?.full_name || c.customer?.email || c.number
  const last = c.one_card ? c.one_card.last_visit_at : c.last_visit_at
  return (
    <Link
      href={`/loyalty/cards/${c.id}`}
      className={`gx-row gx-r-member focus-visible:ring-ring/50 outline-none focus-visible:rounded-lg focus-visible:ring-3 ${oneCard ? "" : "min-[761px]:!grid-cols-[1.4fr_1.8fr_0.9fr_0.8fr_24px]"}`}
    >
      <div className="flex min-w-0 items-center gap-4">
        <Avatar name={name} seed={c.customer?.id} />
        <div className="min-w-0">
          <p className="truncate font-medium">{name}</p>
          <p className="tabular text-muted-foreground text-xs">{c.number}</p>
        </div>
        {c.status === "blocked" ? <Tag tone="red">{t("loyalty.status.blocked")}</Tag> : null}
      </div>
      <div className="gx-below min-w-0 space-y-2">
        {c.one_card ? (
          c.one_card.programs.map((p) => (
            <ProgressLine key={p.card_id} name={p.name} type={p.type} balance={p.balance} required={p.stamps_required} tone={toneOf(p.name)} />
          ))
        ) : (
          <ProgressLine
            name={c.program?.name ?? "–"}
            type={c.program?.type}
            balance={c.balance}
            required={c.program?.stamps_required ?? null}
            tone={toneOf(c.program?.name ?? "")}
          />
        )}
      </div>
      {oneCard ? (
        <span className="tabular text-right font-medium min-[761px]:text-left">
          {c.one_card && c.one_card.money !== null ? formatMoney(c.one_card.money, currency) : "–"}
        </span>
      ) : null}
      <span className="gx-hide tabular">{c.one_card ? c.one_card.visits : c.visits}</span>
      <span className="gx-hide text-muted-foreground text-xs">{last ? formatRelative(last) : t("insights.guests.noVisit")}</span>
      <ChevronRight className="gx-hide text-muted-foreground size-5" aria-hidden />
    </Link>
  )
}

function LoyaltyContent() {
  const t = useT()
  const { can, user } = useAuth()
  const programs = useLoyaltyPrograms()
  const [search, setSearch] = useState("")
  const [programId, setProgramId] = useState(ALL)
  const [status, setStatus] = useState(ALL)
  const [page, setPage] = useState(1)
  const [enrolling, setEnrolling] = useState(false)
  const cards = useLoyaltyCards(
    { search: useDebounce(search), programId: programId === ALL ? undefined : programId, status: status === ALL ? undefined : status },
    page,
  )
  const insights = useLoyaltyInsights(programId === ALL ? undefined : programId)
  const list = programs.data ?? []
  const currency = user?.restaurant?.currency ?? "EUR"
  const programName = (p: LoyaltyProgram) => (p.status === "archived" ? `${p.name} (${t("loyalty.archived")})` : p.name)
  const manage = can("loyalty.manage")
  // One card for everything: one row per guest with all programs and the money (unless one program is picked).
  const oneCardList = !!user?.restaurant?.settings?.one_card && programId === ALL

  const toneOf = (name: string) => (list.findIndex((p) => p.name === name) % 2 === 1 ? "vio" : "pri")
  const active = list.find((p) => p.status === "active")

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("nav.loyalty")}
        description={t("loyalty.description")}
        actions={
          manage ? (
            <Button asChild>
              <Link href="/loyalty/programs/new">
                <Plus /> {t("loyalty.newProgram")}
              </Link>
            </Button>
          ) : null
        }
      />

      <div className="space-y-4">
        <section aria-label={t("loyalty.programs")}>
          {programs.isLoading ? (
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              {Array.from({ length: 3 }).map((_, i) => (
                <Skeleton key={i} className="h-96 rounded-2xl" />
              ))}
            </div>
          ) : programs.error && !programs.data ? (
            <Panel>
              <QueryError error={programs.error} onRetry={() => void programs.refetch()} />
            </Panel>
          ) : list.length ? (
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              {list.map((p, i) => (
                <ProgramCard key={p.id} program={p} stats={insights.data?.programs.find((x) => x.id === p.id)} order={i} />
              ))}
            </div>
          ) : (
            <Panel>
              <EmptyState
                icon={Star}
                title={t("loyalty.programsEmptyTitle")}
                description={t("loyalty.programsEmptyText")}
                action={
                  manage ? (
                    <Button asChild>
                      <Link href="/loyalty/programs/new">
                        <Plus /> {t("loyalty.newProgram")}
                      </Link>
                    </Button>
                  ) : undefined
                }
              />
            </Panel>
          )}
        </section>

        {list.length && insights.data ? (
          <LoyaltyCharts data={insights.data} messageProgram={manage ? (programId === ALL ? active?.id : programId) : undefined} />
        ) : null}

        {can("settings.manage") ? <OneCardSwitch /> : null}

        {list.length ? (
          <Panel
            order={4}
            title={t("loyalty.members")}
            aside={
              manage && active ? (
                <Button variant="outline" size="sm" onClick={() => setEnrolling(true)}>
                  <UserPlus /> {t("loyalty.addMember")}
                </Button>
              ) : null
            }
          >
            <div className="mt-4 flex flex-wrap gap-2">
              <SearchField
                value={search}
                onChange={(value) => {
                  setSearch(value)
                  setPage(1)
                }}
                placeholder={t("loyalty.searchPlaceholder")}
                label={t("loyalty.searchLabel")}
              />
              {list.length > 1 && list.length <= 4 ? (
                <Segmented
                  value={programId}
                  onChange={(v) => {
                    setProgramId(v)
                    setPage(1)
                  }}
                  label={t("loyalty.col.program")}
                  options={[{ value: ALL, label: t("insights.typeAll") }, ...list.map((p) => ({ value: p.id, label: programName(p) }))]}
                />
              ) : list.length > 4 ? (
                <Select value={programId} onValueChange={(v) => (setProgramId(v), setPage(1))}>
                  <SelectTrigger className="sm:w-56" aria-label={t("loyalty.col.program")}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={ALL}>{t("loyalty.allPrograms")}</SelectItem>
                    {list.map((p) => (
                      <SelectItem key={p.id} value={p.id}>
                        {programName(p)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              ) : null}
              <Select value={status} onValueChange={(v) => (setStatus(v), setPage(1))}>
                <SelectTrigger className="sm:w-40" aria-label={t("loyalty.col.status")}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>{t("loyalty.allStatuses")}</SelectItem>
                  <SelectItem value="active">{t("loyalty.status.active")}</SelectItem>
                  <SelectItem value="blocked">{t("loyalty.status.blocked")}</SelectItem>
                </SelectContent>
              </Select>
            </div>
            {cards.isLoading ? (
              <ListLoading rows={5} />
            ) : cards.error && !cards.data ? (
              <QueryError error={cards.error} onRetry={() => void cards.refetch()} />
            ) : cards.data?.data.length ? (
              <>
                <div
                  className={`gx-row gx-r-member mt-2 ${oneCardList ? "" : "min-[761px]:!grid-cols-[1.4fr_1.8fr_0.9fr_0.8fr_24px]"}`}
                  data-head="true"
                  aria-hidden="true"
                >
                  <span>{t("loyalty.col.member")}</span>
                  <span>{t("insights.members.progress")}</span>
                  {oneCardList ? <span>{t("onecard.scan.money")}</span> : null}
                  <span>{t("loyalty.col.visits")}</span>
                  <span>{t("loyalty.col.lastVisit")}</span>
                </div>
                <ul>
                  {cards.data.data.map((c) => (
                    <li key={c.id}>
                      <MemberRow card={c} currency={currency} oneCard={oneCardList} toneOf={toneOf} />
                    </li>
                  ))}
                </ul>
                <PaginationBar page={cards.data.meta} onPageChange={setPage} />
              </>
            ) : (
              <EmptyState icon={Users} title={t("loyalty.membersEmptyTitle")} description={t("loyalty.membersEmptyText")} />
            )}
          </Panel>
        ) : null}
      </div>

      <EnrollDialog programs={list} open={enrolling} onOpenChange={setEnrolling} />
    </div>
  )
}

export default function LoyaltyPage() {
  return (
    <RequirePermission permission="loyalty.view">
      <LoyaltyContent />
    </RequirePermission>
  )
}
