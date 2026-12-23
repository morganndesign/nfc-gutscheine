"use client"

import { useState, type CSSProperties } from "react"
import { Loader2, Pencil, RotateCcw, Smartphone } from "lucide-react"
import { toast } from "sonner"
import { PageHeader } from "@/components/common/page-header"
import { ReasonDialog } from "@/components/common/reason-dialog"
import { EmptyState } from "@/components/common/empty-state"
import { QueryError } from "@/components/common/query-error"
import { ShareBar } from "@/components/design/charts"
import { Panel } from "@/components/design/panel"
import { Tag, TONE, type TagTone } from "@/components/design/tag"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { useDeviceAction, useDevices } from "@/lib/api/hooks"
import { useDeviceInsights } from "@/lib/api/insights"
import { errorMessage } from "@/lib/api/client"
import type { Device } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { formatNumber, formatRelative } from "@/lib/format"
import { useConfirm } from "@/components/common/confirm"
import { useT } from "@/lib/i18n"

const TONES: TagTone[] = ["pri", "vio", "grn"]

function RenameDialog({ device, onClose }: { device: Device; onClose: () => void }) {
  const t = useT()
  const action = useDeviceAction()
  const [name, setName] = useState(device.name)

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("devices.renameTitle")}</DialogTitle>
        </DialogHeader>
        <form method="post"
          className="space-y-4"
          onSubmit={async (e) => {
            e.preventDefault()
            try {
              await action.mutateAsync({ id: device.id, action: "rename", name: name.trim() })
              toast.success(t("devices.renamed"))
              onClose()
            } catch (err) {
              toast.error(errorMessage(err))
            }
          }}
        >
          <div className="space-y-2">
            <Label htmlFor="device-name">{t("manage.field.name")}</Label>
            <Input
              id="device-name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              maxLength={120}
              placeholder={t("devices.namePlaceholder")}
              autoFocus
              required
            />
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={action.isPending || !name.trim()}>
              {action.isPending ? <Loader2 className="animate-spin" /> : null} {t("common.save")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function DevicesContent() {
  const t = useT()
  const confirm = useConfirm()
  const { can } = useAuth()
  const { data, isLoading, error, refetch } = useDevices()
  const action = useDeviceAction()
  const [renaming, setRenaming] = useState<Device | null>(null)
  const insights = useDeviceInsights()
  const bookings = new Map(insights.data?.map((d) => [d.id, d.bookings]))
  const most = Math.max(1, ...bookings.values())
  const [revoking, setRevoking] = useState<Device | null>(null)

  const run = async (d: Device, act: "revoke" | "restore") => {
    if (
      act === "restore" &&
      !(await confirm({
        title: t("devices.restoreTitle", { name: d.name }),
        description: t("devices.restoreDescription"),
        confirmLabel: t("devices.restore"),
      }))
    )
      return
    try {
      await action.mutateAsync({ id: d.id, action: act })
      toast.success(act === "revoke" ? t("devices.revokedToast", { name: d.name }) : t("devices.restoredToast", { name: d.name }))
      setRevoking(null)
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("devices.title")}
        description={
          <>
            {data ? <span className="block">{t("insights.devices.count", { count: data.data.filter((d) => d.status === "active").length })}</span> : null}
            <span className="text-xs">{t("devices.description")}</span>
          </>
        }
      />
      {isLoading ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-96 rounded-3xl" />
          ))}
        </div>
      ) : error && !data ? (
        <QueryError error={error} onRetry={() => void refetch()} />
      ) : data?.data.length ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {data.data.map((d, i) => {
            const tone = TONES[i % TONES.length]!
            const count = bookings.get(d.id) ?? 0
            return (
              <section
                key={d.id}
                className="gx-card gx-in flex min-w-0 flex-col gap-4"
                style={{ "--n": i, opacity: d.status === "revoked" ? 0.7 : undefined } as CSSProperties}
                aria-label={d.name}
              >
                <div className="gx-device" style={{ "--c": TONE[tone] } as CSSProperties} aria-hidden>
                  <span data-shape={d.type === "phone" ? "phone" : d.type === "tablet" ? "tablet" : undefined} />
                </div>
                <div className="flex items-start justify-between gap-4">
                  <div className="min-w-0">
                    <h2 className="truncate font-semibold">{d.name}</h2>
                    <p className="text-muted-foreground text-xs">
                      {!d.last_seen_at
                        ? t("devices.neverSeen")
                        : d.last_user
                          ? t("devices.lastSeenBy", { time: formatRelative(d.last_seen_at), name: d.last_user.name })
                          : t("devices.lastSeen", { time: formatRelative(d.last_seen_at) })}
                      {d.last_ip ? `, ${d.last_ip}` : ""}
                    </p>
                  </div>
                  {can("devices.manage") ? (
                    <Button
                      variant="outline"
                      size="icon-sm"
                      aria-label={t("devices.renameAria", { name: d.name })}
                      title={t("devices.rename")}
                      onClick={() => setRenaming(d)}
                    >
                      <Pencil />
                    </Button>
                  ) : null}
                </div>
                {insights.data ? (
                  <div>
                    <p className="gx-big tabular">{formatNumber(count)}</p>
                    <p className="text-muted-foreground text-xs">{t("insights.devices.bookings")}</p>
                    <ShareBar share={count / most} tone={tone} hatched />
                  </div>
                ) : null}
                <div className="mt-auto flex min-h-12 flex-wrap items-center gap-2">
                  {d.is_current ? <Tag tone="grn">{t("devices.thisDevice")}</Tag> : null}
                  {d.status === "revoked" ? <Tag tone="red">{t("devices.revokedBadge")}</Tag> : null}
                  {can("devices.manage") && !d.is_current ? (
                    d.status === "active" ? (
                      <Button variant="outline" onClick={() => setRevoking(d)}>
                        {t("devices.revoke")}
                      </Button>
                    ) : (
                      <Button variant="outline" onClick={() => void run(d, "restore")}>
                        <RotateCcw /> {t("devices.restore")}
                      </Button>
                    )
                  ) : null}
                </div>
              </section>
            )
          })}
        </div>
      ) : (
        <Panel>
          <EmptyState icon={Smartphone} title={t("devices.emptyTitle")} description={t("devices.emptyDescription")} />
        </Panel>
      )}
      {renaming ? <RenameDialog device={renaming} onClose={() => setRenaming(null)} /> : null}
      <ReasonDialog
        open={revoking !== null}
        onOpenChange={(o) => !o && setRevoking(null)}
        title={t("devices.revokeTitle", { name: revoking?.name ?? "" })}
        description={t("devices.revokeDescription")}
        confirmLabel={t("devices.revokeConfirm")}
        destructive
        reasonRequired="none"
        pending={action.isPending}
        onConfirm={() => revoking && void run(revoking, "revoke")}
      />
    </div>
  )
}

export default function DevicesPage() {
  return (
    <RequirePermission permission="devices.view">
      <DevicesContent />
    </RequirePermission>
  )
}
