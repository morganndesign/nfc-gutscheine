"use client"

import { useState, type CSSProperties, type ReactNode } from "react"
import { KeyRound, Loader2, MoreHorizontal, Pencil, Plus, UserCheck, UserX, Users } from "lucide-react"
import { toast } from "sonner"
import { UserStatusBadge } from "@/components/common/user-status-badge"
import { PageHeader } from "@/components/common/page-header"
import { EmptyState } from "@/components/common/empty-state"
import { QueryError } from "@/components/common/query-error"
import { Avatar } from "@/components/design/avatar"
import { Bars, Stair } from "@/components/design/charts"
import { Panel } from "@/components/design/panel"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/components/ui/dropdown-menu"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { useLoyaltyGrant, useRoles, useSaveUser, useSellingGrant, useUserAction, useUsers } from "@/lib/api/hooks"
import { ApiError, errorMessage } from "@/lib/api/client"
import { useTeamInsights } from "@/lib/api/insights"
import type { StaffUser, TeamInsights } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatRelative } from "@/lib/format"
import { formatMoney, formatMoneyShort } from "@/lib/money"
import { cn } from "@/lib/utils"
import { useConfirm } from "@/components/common/confirm"
import { LANGUAGES, toLanguage, useT, type Language } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

function UserDialog({ user, open, onOpenChange }: { user?: StaffUser; open: boolean; onOpenChange: (o: boolean) => void }) {
  const roles = useRoles()
  const save = useSaveUser(user?.id)
  const [name, setName] = useState(user?.name ?? "")
  const [email, setEmail] = useState(user?.email ?? "")
  const t = useT()
  const [role, setRole] = useState<string>(user?.role?.slug ?? "waiter")
  const [locale, setLocale] = useState<Language>(user ? toLanguage(user.locale) : "de")
  const assignable = roles.data?.filter((r) => r.assignable) ?? []
  // Server validation (e-mail already taken, …) is shown next to its field, in the user's language.
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({})
  const fieldError = (field: string) =>
    fieldErrors[field]?.[0] ? (
      <p id={`u-${field}-error`} className="text-destructive text-xs">
        {fieldErrors[field][0]}
      </p>
    ) : null

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{user ? t("team.dialog.editTitle") : t("team.dialog.inviteTitle")}</DialogTitle>
          {!user ? <DialogDescription>{t("team.dialog.inviteDescription")}</DialogDescription> : null}
        </DialogHeader>
        <form method="post"
          className="space-y-4"
          onSubmit={async (e) => {
            e.preventDefault()
            setFieldErrors({})
            try {
              await save.mutateAsync({ name, email, role, locale })
              toast.success(user ? t("team.dialog.updated") : t("team.dialog.invited", { email }))
              onOpenChange(false)
            } catch (err) {
              if (err instanceof ApiError && err.code === "VALIDATION_FAILED") setFieldErrors(err.fieldErrors)
              else toast.error(errorMessage(err))
            }
          }}
        >
          <div className="space-y-2">
            <Label htmlFor="u-name">{t("manage.field.name")}</Label>
            <Input
              id="u-name"
              required
              value={name}
              aria-invalid={!!fieldErrors.name}
              aria-describedby={fieldErrors.name ? "u-name-error" : undefined}
              onChange={(e) => setName(e.target.value)}
            />
            {fieldError("name")}
          </div>
          <div className="space-y-2">
            <Label htmlFor="u-email">{t("manage.field.email")}</Label>
            <Input
              id="u-email"
              type="email"
              required
              value={email}
              aria-invalid={!!fieldErrors.email}
              aria-describedby={fieldErrors.email ? "u-email-error" : undefined}
              onChange={(e) => setEmail(e.target.value)}
            />
            {fieldError("email")}
          </div>
          <div className="space-y-2">
            <Label htmlFor="u-role">{t("team.role")}</Label>
            <Select value={role} onValueChange={setRole}>
              <SelectTrigger id="u-role" className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {assignable.map((r) => (
                  <SelectItem key={r.slug} value={r.slug}>
                    {t(`roles.${r.slug}` as MessageKey)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <p className="text-muted-foreground text-xs">{t(`team.roleDescription.${role}` as MessageKey)}</p>
            {fieldError("role")}
          </div>
          <div className="space-y-2">
            <Label htmlFor="u-locale">{t("common.language")}</Label>
            <Select value={locale} onValueChange={(v) => setLocale(toLanguage(v))}>
              <SelectTrigger id="u-locale" className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {LANGUAGES.map((l) => (
                  <SelectItem key={l.code} value={l.code}>
                    {l.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <p className="text-muted-foreground text-xs">{t("team.dialog.languageHint")}</p>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={save.isPending}>
              {save.isPending ? <Loader2 className="animate-spin" /> : null} {user ? t("common.save") : t("team.dialog.sendInvitation")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

/** Who sold most, and at which hours the till is busy (last 30 days). */
function TeamCharts({ data }: { data: TeamInsights }) {
  const t = useT()
  const people = data.people.slice(0, 5)
  const first = (name: string) => name.split(" ")[0]!
  const busiest = Math.max(...data.hours)
  const peak = data.hours.indexOf(busiest)
  // From the first to the last hour with bookings, and never fewer than eleven columns.
  let from = Math.max(
    0,
    data.hours.findIndex((n) => n > 0),
  )
  let to = Math.max(
    from,
    data.hours.findLastIndex((n) => n > 0),
  )
  while (to - from < 10) {
    if (to < 23) to++
    if (to - from < 10 && from > 0) from--
  }
  return (
    <div className="gx-grid">
      <Panel
        className="gx-c7 gx-w"
        title={people[0]?.sold ? t("insights.team.best", { name: first(people[0].name) }) : t("insights.team.bestNone")}
        description={t("insights.team.bestText")}
      >
        {people.length ? (
          <Stair
            active={0}
            steps={people.map((person) => ({
              key: person.id,
              label: first(person.name),
              value: person.sold,
              figure: formatMoneyShort(person.sold, data.currency),
              note: t("insights.team.times", { count: person.bookings }),
              tip: t("insights.team.tip", { name: person.name, amount: formatMoney(person.sold, data.currency), count: person.bookings }),
            }))}
          />
        ) : null}
      </Panel>
      <Panel
        className="gx-c5 gx-w"
        order={1}
        title={busiest > 0 ? t("insights.team.busy", { hour: peak }) : t("insights.team.busyNone")}
        description={t("insights.team.busyText")}
      >
        <Bars
          tone="grn"
          active={peak - from}
          label={t("insights.team.busyText")}
          bars={data.hours.slice(from, to + 1).map((value, i) => ({
            key: String(from + i),
            label: String(from + i),
            value,
            tip: t("insights.team.busyTip", { from: from + i, to: from + i + 1, count: value }),
          }))}
        />
      </Panel>
    </div>
  )
}

function AccessLine({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="gx-line flex min-h-12 items-center justify-between gap-4">
      <span>{label}</span>
      {children}
    </div>
  )
}

/**
 * One person with what they may do. Selling (decision 2026-12-22): owners always, everyone else as the owner chooses.
 * Loyalty (decision 2026-10-05): owners always, managers if the owner allows it, waiters never.
 */
function PersonCard({
  person: u,
  order,
  self,
  manage,
  grants,
  sells,
  onEdit,
  onAction,
}: {
  person: StaffUser
  order: number
  self: boolean
  manage: boolean
  /** The owner sees and sets who may sell and who may give free credit. */
  grants: boolean
  sells: boolean
  onEdit: () => void
  onAction: (action: "deactivate" | "activate" | "password-reset") => void
}) {
  const t = useT()
  const selling = useSellingGrant()
  const loyalty = useLoyaltyGrant()
  const role = u.role?.slug
  const fixed = (text: string) => <span className="text-muted-foreground text-xs">{text}</span>

  const change = async (grant: typeof selling, allowed: boolean, message: MessageKey) => {
    try {
      await grant.mutateAsync({ id: u.id, allowed })
      toast.success(t(message, { name: u.name }))
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  return (
    <section className="gx-card gx-in flex flex-col gap-6" style={{ "--n": order } as CSSProperties} aria-label={u.name}>
      <div className="flex items-center gap-4">
        <Avatar name={u.name} seed={u.id} className={cn("size-16 text-2xl", u.status !== "active" && "opacity-50 grayscale")} />
        <div className="min-w-0 flex-1">
          <h2 className="truncate font-semibold">{u.name}</h2>
          <p className="text-muted-foreground text-xs">
            {role ? t(`roles.${role}` as MessageKey) : null} {self ? t("team.you") : null}
          </p>
        </div>
        {manage && !self ? (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="outline" size="icon-sm" aria-label={t("team.actionsFor", { name: u.name })}>
                <MoreHorizontal />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem onSelect={onEdit}>
                <Pencil /> {t("common.edit")}
              </DropdownMenuItem>
              <DropdownMenuItem onSelect={() => onAction("password-reset")}>
                <KeyRound /> {u.last_login_at ? t("team.sendPasswordReset") : t("team.resendInvitation")}
              </DropdownMenuItem>
              {u.status === "active" ? (
                <DropdownMenuItem variant="destructive" onSelect={() => onAction("deactivate")}>
                  <UserX /> {t("team.deactivate")}
                </DropdownMenuItem>
              ) : (
                <DropdownMenuItem onSelect={() => onAction("activate")}>
                  <UserCheck /> {t("team.reactivate")}
                </DropdownMenuItem>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        ) : null}
      </div>
      <div>
        <AccessLine label={t("insights.team.access")}>
          {manage && !self ? (
            <Switch
              checked={u.status === "active"}
              aria-label={t("insights.team.accessFor", { name: u.name })}
              onCheckedChange={(on) => onAction(on ? "activate" : "deactivate")}
            />
          ) : (
            fixed(role === "owner" ? t("insights.team.always") : t(u.status === "active" ? "userStatus.active" : "userStatus.deactivated"))
          )}
        </AccessLine>
        {grants && sells ? (
          <AccessLine label={t("insights.team.sell")}>
            {u.can_sell_vouchers === null ? (
              fixed(t("team.selling.always"))
            ) : (
              <Switch
                checked={u.can_sell_vouchers}
                disabled={selling.isPending}
                aria-label={t("team.selling.switch", { name: u.name })}
                onCheckedChange={(on) => void change(selling, on, on ? "team.selling.allowed" : "team.selling.revoked")}
              />
            )}
          </AccessLine>
        ) : null}
        {grants ? (
          <AccessLine label={t("insights.team.give")}>
            {role === "manager" ? (
              <Switch
                checked={!!u.can_give_loyalty}
                disabled={loyalty.isPending}
                aria-label={t("team.loyalty.switch", { name: u.name })}
                onCheckedChange={(on) => void change(loyalty, on, on ? "team.loyalty.allowed" : "team.loyalty.revoked")}
              />
            ) : (
              fixed(t(role === "owner" ? "insights.team.always" : "insights.team.never"))
            )}
          </AccessLine>
        ) : null}
      </div>
      <div className="mt-auto flex items-end justify-between gap-4">
        <p className="text-muted-foreground min-w-0 text-xs">
          <span className="block truncate" title={u.email}>
            {u.email}
          </span>
          {u.last_login_at ? t("insights.team.last", { time: formatRelative(u.last_login_at) }) : t("insights.team.lastNever")}
        </p>
        <UserStatusBadge user={u} />
      </div>
    </section>
  )
}

function TeamContent() {
  const t = useT()
  const confirm = useConfirm()
  const { user: me, can } = useAuth()
  const { data, isLoading, error, refetch } = useUsers()
  const action = useUserAction()
  const [editing, setEditing] = useState<StaffUser | "new" | null>(null)
  const insights = useTeamInsights()
  const manage = can("users.manage")
  const grants = manage && me?.role.slug === "owner"
  const sells = !!me?.modules.includes("vouchers")

  const run = async (u: StaffUser, act: "deactivate" | "activate" | "password-reset") => {
    const invited = !u.last_login_at
    const ask =
      act === "deactivate"
        ? {
            title: t("team.confirmDeactivate.title", { name: u.name }),
            description: t("team.confirmDeactivate.description", { name: u.name }),
            confirmLabel: t("team.deactivate"),
            destructive: true,
          }
        : act === "activate"
          ? {
              title: t("team.confirmReactivate.title", { name: u.name }),
              description: t("team.confirmReactivate.description", { name: u.name }),
              confirmLabel: t("team.reactivate"),
            }
          : invited
            ? {
                title: t("team.confirmResend.title"),
                description: t("team.confirmResend.description", { email: u.email }),
                confirmLabel: t("team.resendInvitation"),
              }
            : {
                title: t("team.confirmReset.title"),
                description: t("team.confirmReset.description", { email: u.email }),
                confirmLabel: t("team.confirmReset.confirm"),
              }
    if (!(await confirm(ask))) return
    const msg =
      act === "deactivate"
        ? t("team.deactivated", { name: u.name })
        : act === "activate"
          ? t("team.reactivated", { name: u.name })
          : invited
            ? t("team.invitationResent")
            : t("team.passwordResetSent")
    try {
      await action.mutateAsync({ id: u.id, action: act })
      toast.success(msg)
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("team.title")}
        description={
          data ? t("insights.team.count", { active: data.data.filter((u) => u.status === "active").length, total: data.data.length }) : t("team.description")
        }
        actions={
          manage ? (
            <Button onClick={() => setEditing("new")}>
              <Plus /> {t("team.invite")}
            </Button>
          ) : null
        }
      />
      <div className="space-y-4">
        {insights.data && sells ? <TeamCharts data={insights.data} /> : null}
        {isLoading ? (
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {Array.from({ length: 4 }).map((_, i) => (
              <Skeleton key={i} className="h-80 rounded-3xl" />
            ))}
          </div>
        ) : error && !data ? (
          <Panel>
            <QueryError error={error} onRetry={() => void refetch()} />
          </Panel>
        ) : data?.data.length ? (
          <>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
              {data.data.map((u, i) => (
                <PersonCard
                  key={u.id}
                  person={u}
                  order={i + 2}
                  self={u.id === me?.id}
                  manage={manage}
                  grants={grants}
                  sells={sells}
                  onEdit={() => setEditing(u)}
                  onAction={(act) => void run(u, act)}
                />
              ))}
            </div>
            {grants ? (
              <dl className="text-muted-foreground grid gap-4 px-6 text-xs md:grid-cols-2">
                {sells ? (
                  <div>
                    <dt className="text-foreground font-medium">{t("insights.team.sell")}</dt>
                    <dd>{t("team.selling.description")}</dd>
                  </div>
                ) : null}
                <div>
                  <dt className="text-foreground font-medium">{t("insights.team.give")}</dt>
                  <dd>{t("team.loyalty.description")}</dd>
                </div>
              </dl>
            ) : null}
          </>
        ) : (
          <Panel>
            <EmptyState icon={Users} title={t("team.empty")} />
          </Panel>
        )}
      </div>
      {editing ? (
        <UserDialog
          key={editing === "new" ? "new" : editing.id}
          user={editing === "new" ? undefined : editing}
          open
          onOpenChange={(o) => !o && setEditing(null)}
        />
      ) : null}
    </div>
  )
}

export default function TeamPage() {
  return (
    <RequirePermission permission="users.view">
      <TeamContent />
    </RequirePermission>
  )
}
