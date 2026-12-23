"use client"

import { use, useEffect, useState } from "react"
import { Archive, Download, ExternalLink, Gift, Loader2, Pencil, Plus, Trash2 } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { CopyButton } from "@/components/common/copy-button"
import { BackLink, PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { Panel } from "@/components/design/panel"
import { IconChip, Tag } from "@/components/design/tag"
import { tilt } from "@/components/design/tilt"
import { RequirePermission } from "@/components/layout/auth-guard"
import { ProgramForm } from "@/components/loyalty/program-form"
import { ProgramAutomation, ProgramMessages } from "@/components/loyalty/program-messages"
import { loyaltyAmount } from "@/components/loyalty/units"
import { WalletDesign } from "@/components/loyalty/wallet-design"
import { LockScreen, sampleFields, useProgramLook, WalletPass } from "@/components/loyalty/wallet-pass"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { errorMessage } from "@/lib/api/client"
import { useArchiveProgram, useDeleteReward, useLoyaltyProgram, useSaveReward } from "@/lib/api/loyalty"
import type { LoyaltyProgram, LoyaltyReward } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"
import { svgDataUrl } from "@/lib/svg"

function RewardDialog({
  program,
  reward,
  open,
  onOpenChange,
}: {
  program: LoyaltyProgram
  reward: LoyaltyReward | null
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const t = useT()
  const save = useSaveReward()
  const [name, setName] = useState("")
  const [cost, setCost] = useState("")
  const [active, setActive] = useState(true)

  useEffect(() => {
    if (open) {
      setName(reward?.name ?? "")
      setCost(String(reward?.cost ?? (program.type === "stamps" ? (program.stamps_required ?? 10) : 100)))
      setActive(reward?.active ?? true)
    }
  }, [open, reward, program])

  const costNumber = /^\d+$/.test(cost.trim()) ? Number(cost.trim()) : 0
  const valid = name.trim() !== "" && costNumber >= 1 && costNumber <= 1_000_000

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t(reward ? "loyalty.program.editReward" : "loyalty.program.addReward")}</DialogTitle>
        </DialogHeader>
        <form method="post"
          className="space-y-4"
          onSubmit={async (e) => {
            e.preventDefault()
            if (!valid) return
            try {
              await save.mutateAsync({ programId: program.id, id: reward?.id, input: { name: name.trim(), cost: costNumber, active } })
              toast.success(t("loyalty.program.rewardSaved"))
              onOpenChange(false)
            } catch (err) {
              toast.error(errorMessage(err))
            }
          }}
        >
          <div className="space-y-1.5">
            <Label htmlFor="reward-name">{t("loyalty.program.rewardName")}</Label>
            <Input
              id="reward-name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              maxLength={120}
              placeholder={t("loyalty.program.rewardNamePlaceholder")}
              required
            />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="reward-cost">{t("loyalty.program.rewardCost")}</Label>
            <Input id="reward-cost" type="number" inputMode="numeric" min={1} value={cost} onChange={(e) => setCost(e.target.value)} />
            <p className="text-muted-foreground text-xs">{loyaltyAmount(t, program.type, costNumber)}</p>
          </div>
          <div className="flex items-center justify-between gap-4">
            <Label htmlFor="reward-active">{t("loyalty.program.rewardOffered")}</Label>
            <Switch id="reward-active" checked={active} onCheckedChange={setActive} />
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={!valid || save.isPending}>
              {save.isPending ? <Loader2 className="animate-spin" /> : null}
              {t("common.save")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function Rewards({ program, manage }: { program: LoyaltyProgram; manage: boolean }) {
  const t = useT()
  const [editing, setEditing] = useState<LoyaltyReward | null>(null)
  const [open, setOpen] = useState(false)
  const confirm = useConfirm()
  const remove = useDeleteReward()
  const editable = manage && program.status === "active"

  async function onDelete(reward: LoyaltyReward) {
    const ok = await confirm({
      title: t("loyalty.program.deleteRewardTitle", { name: reward.name }),
      description: t("loyalty.program.deleteRewardBody"),
      confirmLabel: t("common.delete"),
      destructive: true,
    })
    if (!ok) return
    try {
      await remove.mutateAsync(reward.id)
      toast.success(t("loyalty.program.rewardDeleted"))
    } catch (err) {
      toast.error(errorMessage(err))
    }
  }

  return (
    <Panel title={t("loyalty.program.rewards")} description={t("loyalty.program.rewardsHint")}>
      {program.rewards.length ? (
        <ul className="mt-4">
          {program.rewards.map((r) => (
            <li key={r.id} className="gx-line flex items-center gap-4 py-3">
              <IconChip tone="pri">
                <Gift className="size-5" />
              </IconChip>
              <div className="min-w-0 flex-1">
                <p className="truncate font-medium">{r.name}</p>
                <p className="text-muted-foreground text-xs">{loyaltyAmount(t, program.type, r.cost)}</p>
              </div>
              {r.active ? null : <Tag tone="dim">{t("loyalty.program.rewardHidden")}</Tag>}
              {editable ? (
                <Button variant="outline" size="icon-sm" aria-label={t("loyalty.program.editReward")} onClick={() => (setEditing(r), setOpen(true))}>
                  <Pencil />
                </Button>
              ) : null}
              {editable && r.removable ? (
                <Button
                  variant="outline"
                  size="icon-sm"
                  aria-label={t("loyalty.program.deleteReward")}
                  disabled={remove.isPending}
                  onClick={() => void onDelete(r)}
                >
                  <Trash2 />
                </Button>
              ) : null}
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-muted-foreground py-6">{t("loyalty.program.noRewards")}</p>
      )}
      {editable && program.rewards.length < 20 ? (
        <div className="mt-4">
          <Button variant="outline" onClick={() => (setEditing(null), setOpen(true))}>
            <Plus /> {t("loyalty.program.addReward")}
          </Button>
        </div>
      ) : null}
      <RewardDialog program={program} reward={editing} open={open} onOpenChange={setOpen} />
    </Panel>
  )
}

function JoinCard({ program }: { program: LoyaltyProgram }) {
  const t = useT()
  const qr = svgDataUrl(program.join_qr_svg)
  return (
    <Panel title={t("loyalty.program.joinTitle")} description={t("loyalty.program.joinText")}>
      <div className="mt-4 grid gap-6 sm:grid-cols-[1fr_auto]">
        <div className="space-y-3">
          <div className="flex gap-2">
            <Input value={program.join_url} readOnly aria-label={t("loyalty.program.joinTitle")} className="font-mono text-xs" />
            <CopyButton value={program.join_url} />
          </div>
          <Button asChild variant="outline" size="sm">
            <a href={program.join_url} target="_blank" rel="noopener">
              <ExternalLink /> {t("loyalty.program.openJoin")}
            </a>
          </Button>
        </div>
        <div className="flex flex-col items-center gap-2">
          {/* eslint-disable-next-line @next/next/no-img-element -- generated QR */}
          <img src={qr} alt={program.join_url} className="size-40 rounded-2xl bg-white p-3" />
          <Button asChild variant="outline" size="sm">
            <a href={qr} download={`loyalty-${program.join_code}.svg`}>
              <Download /> {t("loyalty.program.downloadQr")}
            </a>
          </Button>
        </div>
      </div>
    </Panel>
  )
}

const TABS = ["messages", "rewards", "auto", "design", "settings"] as const
type Tab = (typeof TABS)[number]

/** The program's sections, one tab each; the open tab stays in the address (?tab=…) so a reload keeps it. */
function ProgramTabs({ program, manage }: { program: LoyaltyProgram; manage: boolean }) {
  const t = useT()
  const tabs: Tab[] = manage ? [...TABS] : ["rewards"]
  const [tab, setTab] = useState<Tab>(() => {
    const asked = typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("tab") : null
    return tabs.find((x) => x === asked) ?? tabs[0]
  })
  const label: Record<Tab, string> = {
    messages: t("insights.program.tab"),
    rewards: t("loyalty.program.rewards"),
    auto: t("loyalty.auto.title"),
    design: t("wallet.design.tab"),
    settings: t("wallet.tab.settings"),
  }
  // What is being written in the messages and automatic tabs, for the lock screen beside it.
  const [writing, setWriting] = useState("")
  const look = useProgramLook(program)
  const lockScreen = tab === "messages" || tab === "auto"
  const sample = program.type === "stamps" ? Math.max(1, Math.round((program.stamps_required ?? 10) * 0.4)) : 120

  return (
    <Tabs
      value={tab}
      onValueChange={(value) => {
        setTab(value as Tab)
        setWriting("")
        const url = new URL(window.location.href)
        url.searchParams.set("tab", value)
        url.searchParams.delete("audience")
        window.history.replaceState(null, "", url)
      }}
    >
      {tabs.length > 1 ? (
        // Wraps onto a second row on narrow screens instead of scrolling.
        <TabsList className="h-auto flex-wrap shadow-none">
          {tabs.map((x) => (
            <TabsTrigger key={x} value={x}>
              {label[x]}
            </TabsTrigger>
          ))}
        </TabsList>
      ) : null}
      {tab === "design" ? (
        <TabsContent value="design" className="text-base">
          <WalletDesign key={`design-${program.id}`} program={program} />
        </TabsContent>
      ) : (
        <div className="gx-grid">
          <div className="gx-c8 gx-w text-base [&_[data-slot=tabs-content]]:text-base">
            {manage ? (
              <TabsContent value="messages">
                <ProgramMessages program={program} onWriting={setWriting} />
              </TabsContent>
            ) : null}
            <TabsContent value="rewards" className="space-y-4">
              <Rewards program={program} manage={manage} />
              {!manage && program.status !== "archived" ? <JoinCard program={program} /> : null}
            </TabsContent>
            {manage ? (
              <>
                <TabsContent value="auto">
                  <ProgramAutomation key={`auto-${program.id}`} program={program} onWriting={setWriting} />
                </TabsContent>
                <TabsContent value="settings" className="space-y-4">
                  <ProgramForm key={program.id} program={program} />
                  <JoinCard program={program} />
                </TabsContent>
              </>
            ) : null}
          </div>
          <Panel
            className="gx-c4 gx-w self-start lg:sticky lg:top-24"
            order={1}
            title={t(lockScreen ? "insights.program.reaches" : "insights.program.guestCard")}
          >
            <div className="mx-auto mt-4 w-full max-w-[400px]">
              {lockScreen ? (
                <LockScreen
                  look={look}
                  text={
                    writing.trim() || (tab === "messages" ? t("insights.program.sampleMessage") : (program.location_text ?? t("insights.program.sampleNear")))
                  }
                />
              ) : (
                <div className="gx-flip" {...tilt}>
                  <div>
                    <WalletPass
                      look={look}
                      type={program.type}
                      balance={sample}
                      required={program.stamps_required}
                      fields={sampleFields(t, program, sample)}
                      qr
                    />
                  </div>
                </div>
              )}
            </div>
          </Panel>
        </div>
      )}
    </Tabs>
  )
}

function ProgramContent({ id }: { id: string }) {
  const t = useT()
  const { can, user } = useAuth()
  const confirm = useConfirm()
  const { data: program, isLoading, error, refetch } = useLoyaltyProgram(id)
  const archive = useArchiveProgram()
  const manage = can("loyalty.manage")

  if (isLoading) return <Skeleton className="h-96 w-full rounded-2xl" />
  if (error || !program) return <QueryError error={error} onRetry={() => void refetch()} />

  return (
    <div className="space-y-6">
      <PageHeader
        back={<BackLink href="/loyalty">{t("nav.loyalty")}</BackLink>}
        title={program.name}
        description={
          program.type === "stamps"
            ? t("loyalty.stampsRule", { count: program.stamps_required ?? 0 })
            : t("loyalty.pointsRule", { count: program.points_per_unit ?? 0, currency: user?.restaurant?.currency ?? "EUR" })
        }
        actions={
          manage && program.status === "active" ? (
            <Button
              variant="outline"
              disabled={archive.isPending}
              onClick={async () => {
                const ok = await confirm({
                  title: t("loyalty.program.archiveTitle", { name: program.name }),
                  description: t("loyalty.program.archiveBody"),
                  confirmLabel: t("loyalty.program.archive"),
                  destructive: true,
                })
                if (!ok) return
                try {
                  await archive.mutateAsync(program.id)
                  toast.success(t("loyalty.program.archivedToast"))
                } catch (err) {
                  toast.error(errorMessage(err))
                }
              }}
            >
              <Archive /> {t("loyalty.program.archive")}
            </Button>
          ) : null
        }
      />
      {program.status === "archived" ? <p className="bg-card rounded-2xl px-6 py-4">{t("loyalty.program.archivedBanner")}</p> : null}
      <ProgramTabs program={program} manage={manage && program.status === "active"} />
    </div>
  )
}

export default function ProgramPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params)
  return (
    <RequirePermission permission="loyalty.view">
      <ProgramContent id={id} />
    </RequirePermission>
  )
}
