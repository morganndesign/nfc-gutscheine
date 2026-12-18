"use client"

import { useState } from "react"
import Link from "next/link"
import { useRouter } from "next/navigation"
import { Plus, Search, Star, UserPlus, Users } from "lucide-react"
import { toast } from "sonner"
import { PageHeader } from "@/components/common/page-header"
import { EmptyState } from "@/components/common/empty-state"
import { QueryError } from "@/components/common/query-error"
import { PaginationBar } from "@/components/common/pagination-bar"
import { RequirePermission } from "@/components/layout/auth-guard"
import { EnrollDialog } from "@/components/loyalty/enroll-dialog"
import { loyaltyAmount } from "@/components/loyalty/units"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Input } from "@/components/ui/input"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { useDebounce } from "@/hooks/use-debounce"
import { errorMessage } from "@/lib/api/client"
import { useLoyaltyCards, useLoyaltyPrograms, useOneCardSetting } from "@/lib/api/loyalty"
import type { LoyaltyProgram } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatDate } from "@/lib/format"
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
    <section className="bg-card flex items-start gap-4 rounded-2xl border p-4" aria-labelledby="one-card-title">
      <div className="min-w-0 flex-1 space-y-1">
        <h2 id="one-card-title" className="text-base font-semibold">
          {t("onecard.setting.title")}
        </h2>
        <p className="text-muted-foreground text-sm">{t("onecard.setting.text")}</p>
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

function ProgramCard({ program }: { program: LoyaltyProgram }) {
  const t = useT()
  const { user } = useAuth()
  return (
    <Link
      href={`/loyalty/programs/${program.id}`}
      className="bg-card hover:border-foreground/20 focus-visible:ring-ring block rounded-2xl border p-4 transition-colors focus-visible:ring-2 focus-visible:outline-none"
    >
      <div className="flex items-start gap-3">
        <span aria-hidden className="mt-1 size-3 shrink-0 rounded-full" style={{ background: program.color }} />
        <div className="min-w-0 flex-1">
          <p className="truncate font-medium">{program.name}</p>
          <p className="text-muted-foreground text-sm">
            {program.type === "stamps"
              ? t("loyalty.stampsRule", { count: program.stamps_required ?? 0 })
              : t("loyalty.pointsRule", { count: program.points_per_unit ?? 0, currency: user?.restaurant?.currency ?? "EUR" })}
          </p>
        </div>
      </div>
      <div className="mt-3 flex flex-wrap gap-1.5">
        <Badge variant="secondary">{t(program.type === "stamps" ? "loyalty.type.stamps" : "loyalty.type.points")}</Badge>
        {program.status === "archived" ? <Badge variant="outline">{t("loyalty.archived")}</Badge> : null}
        {program.status === "active" && !program.join_enabled ? <Badge variant="outline">{t("loyalty.joinOff")}</Badge> : null}
      </div>
    </Link>
  )
}

function LoyaltyContent() {
  const t = useT()
  const router = useRouter()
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
  const list = programs.data ?? []
  const manage = can("loyalty.manage")
  // One card for everything: one row per guest with all programs and the money (unless one program is picked).
  const oneCardList = !!user?.restaurant?.settings?.one_card && programId === ALL

  return (
    <div className="space-y-8">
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

      {can("settings.manage") ? <OneCardSwitch /> : null}

      <section className="space-y-3" aria-labelledby="loyalty-programs">
        <h2 id="loyalty-programs" className="text-base font-semibold">
          {t("loyalty.programs")}
        </h2>
        {programs.isLoading ? (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-28 rounded-2xl" />
            ))}
          </div>
        ) : programs.error && !programs.data ? (
          <QueryError error={programs.error} onRetry={() => void programs.refetch()} />
        ) : list.length ? (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {list.map((p) => (
              <ProgramCard key={p.id} program={p} />
            ))}
          </div>
        ) : (
          <div className="bg-card rounded-2xl border">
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
          </div>
        )}
      </section>

      {list.length ? (
        <section className="space-y-3" aria-labelledby="loyalty-members">
          <div className="flex items-center justify-between gap-3">
            <h2 id="loyalty-members" className="text-base font-semibold">
              {t("loyalty.members")}
            </h2>
            {manage && list.some((p) => p.status === "active") ? (
              <Button variant="outline" size="sm" onClick={() => setEnrolling(true)}>
                <UserPlus /> {t("loyalty.addMember")}
              </Button>
            ) : null}
          </div>
          <div className="bg-card overflow-hidden rounded-2xl border">
            <div className="flex flex-col gap-2 border-b p-3 sm:flex-row">
              <div className="relative flex-1">
                <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                <Input
                  value={search}
                  onChange={(e) => (setSearch(e.target.value), setPage(1))}
                  placeholder={t("loyalty.searchPlaceholder")}
                  className="h-9 pl-9"
                  aria-label={t("loyalty.searchLabel")}
                />
              </div>
              {list.length > 1 ? (
                <Select value={programId} onValueChange={(v) => (setProgramId(v), setPage(1))}>
                  <SelectTrigger className="h-9 sm:w-48" aria-label={t("loyalty.col.program")}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={ALL}>{t("loyalty.allPrograms")}</SelectItem>
                    {list.map((p) => (
                      <SelectItem key={p.id} value={p.id}>
                        {p.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              ) : null}
              <Select value={status} onValueChange={(v) => (setStatus(v), setPage(1))}>
                <SelectTrigger className="h-9 sm:w-36" aria-label={t("loyalty.col.status")}>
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
              <div className="space-y-2 p-4">
                {Array.from({ length: 5 }).map((_, i) => (
                  <Skeleton key={i} className="h-10 w-full" />
                ))}
              </div>
            ) : cards.error && !cards.data ? (
              <QueryError error={cards.error} onRetry={() => void cards.refetch()} />
            ) : cards.data?.data.length ? (
              <>
                <Table>
                  <TableHeader>
                    <TableRow className="hover:bg-transparent">
                      <TableHead className="pl-4">{t("loyalty.col.member")}</TableHead>
                      <TableHead className="hidden md:table-cell">{t("loyalty.col.program")}</TableHead>
                      <TableHead className="text-right">{oneCardList ? t("onecard.scan.money") : t("loyalty.col.balance")}</TableHead>
                      <TableHead className="hidden text-right sm:table-cell">{t("loyalty.col.visits")}</TableHead>
                      <TableHead className="hidden pr-4 md:table-cell">{t("loyalty.col.lastVisit")}</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {cards.data.data.map((c) => (
                      <TableRow key={c.id} className="cursor-pointer" onClick={() => router.push(`/loyalty/cards/${c.id}`)}>
                        <TableCell className="pl-4">
                          <Link
                            href={`/loyalty/cards/${c.id}`}
                            className="font-medium hover:underline focus-visible:underline focus-visible:outline-none"
                            onClick={(e) => e.stopPropagation()}
                          >
                            {c.customer?.full_name || c.customer?.email || c.number}
                          </Link>
                          <span className="text-muted-foreground block text-xs tabular-nums">
                            {c.number}
                            {c.status === "blocked" ? ` · ${t("loyalty.status.blocked")}` : ""}
                          </span>
                        </TableCell>
                        {c.one_card ? (
                          <>
                            <TableCell className="text-muted-foreground hidden md:table-cell">
                              <ul className="space-y-0.5">
                                {c.one_card.programs.map((p) => (
                                  <li key={p.card_id} className="flex items-center gap-2">
                                    <span aria-hidden className="size-2 shrink-0 rounded-full" style={{ background: p.color }} />
                                    <span>{p.name}</span>
                                    <span className="tabular-nums">
                                      {p.type === "stamps" && p.stamps_required
                                        ? t("loyalty.card.progress", { count: p.balance, required: p.stamps_required })
                                        : loyaltyAmount(t, p.type, p.balance)}
                                    </span>
                                  </li>
                                ))}
                              </ul>
                            </TableCell>
                            <TableCell className="tabular text-right">
                              {c.one_card.money !== null ? formatMoney(c.one_card.money, user?.restaurant?.currency ?? "EUR") : "—"}
                            </TableCell>
                            <TableCell className="tabular hidden text-right sm:table-cell">{c.one_card.visits}</TableCell>
                            <TableCell className="text-muted-foreground hidden pr-4 md:table-cell">
                              {c.one_card.last_visit_at ? formatDate(c.one_card.last_visit_at) : "—"}
                            </TableCell>
                          </>
                        ) : (
                          <>
                            <TableCell className="text-muted-foreground hidden md:table-cell">{c.program?.name ?? "—"}</TableCell>
                            <TableCell className="tabular text-right">{loyaltyAmount(t, c.program?.type, c.balance)}</TableCell>
                            <TableCell className="tabular hidden text-right sm:table-cell">{c.visits}</TableCell>
                            <TableCell className="text-muted-foreground hidden pr-4 md:table-cell">{c.last_visit_at ? formatDate(c.last_visit_at) : "—"}</TableCell>
                          </>
                        )}
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
                <PaginationBar page={cards.data.meta} onPageChange={setPage} />
              </>
            ) : (
              <EmptyState icon={Users} title={t("loyalty.membersEmptyTitle")} description={t("loyalty.membersEmptyText")} />
            )}
          </div>
        </section>
      ) : null}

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
