"use client"

import { Loader2 } from "lucide-react"
import { toast } from "sonner"
import { useConfirm } from "@/components/common/confirm"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { usePlatformModules, useUpdateRestaurantModules, useUpdateSystemSettings } from "@/lib/api/hooks"
import { errorMessage } from "@/lib/api/client"
import { MODULE_KEYS, type ModuleKey, type Restaurant } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"
import { formatMoney } from "@/lib/money"

const LABEL: Record<ModuleKey, MessageKey> = {
  vouchers: "admin.modules.vouchers",
  cards: "admin.modules.cards",
  loyalty: "admin.modules.loyalty",
}

const HINT: Record<ModuleKey, MessageKey> = {
  vouchers: "admin.modules.vouchersHint",
  cards: "admin.modules.cardsHint",
  loyalty: "admin.modules.loyaltyHint",
}

function balances(perCurrency: Record<string, number>): string {
  return Object.entries(perCurrency)
    .filter(([, amount]) => amount > 0)
    .map(([currency, amount]) => formatMoney(amount, currency))
    .join(", ")
}

function ModuleRow({
  module,
  checked,
  disabled,
  note,
  onChange,
}: {
  module: ModuleKey
  checked: boolean
  disabled: boolean
  note?: string
  onChange: (on: boolean) => void
}) {
  const t = useT()
  const id = `module-${module}`
  return (
    <div className="flex items-start justify-between gap-4">
      <div className="space-y-1">
        <Label htmlFor={id}>{t(LABEL[module])}</Label>
        <p className="text-muted-foreground text-xs">{t(HINT[module])}</p>
        {note ? <p className="text-xs text-amber-600 dark:text-amber-400">{note}</p> : null}
      </div>
      <Switch id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
    </div>
  )
}

/** Which modules the platform offers at all. Switching one off hides it for every restaurant; no data is deleted. */
export function PlatformModulesCard() {
  const t = useT()
  const confirm = useConfirm()
  const { data } = usePlatformModules()
  const update = useUpdateSystemSettings()

  const change = async (key: ModuleKey, setting: string, on: boolean) => {
    if (!on && data) {
      const open = key === "vouchers" ? balances(data.outstanding_voucher_balance) : ""
      const ok = await confirm({
        title: t("admin.modules.platformOffTitle", { module: t(LABEL[key]) }),
        description: open ? t("admin.modules.openVouchersWarning", { amount: open }) : t("admin.modules.platformOffText"),
        confirmLabel: t("admin.modules.switchOff"),
        destructive: true,
      })
      if (!ok) return
    }
    try {
      await update.mutateAsync([{ key: setting, value: on }])
      toast.success(t("admin.settings.saved"))
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("admin.modules.title")}</CardTitle>
        <CardDescription>{t("admin.modules.platformDescription")}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        {!data ? (
          <Skeleton className="h-24 w-full" />
        ) : (
          data.modules.map((m) => (
            <ModuleRow key={m.key} module={m.key} checked={m.enabled} disabled={update.isPending} onChange={(on) => void change(m.key, m.setting, on)} />
          ))
        )}
        {update.isPending ? <Loader2 className="text-muted-foreground size-4 animate-spin" /> : null}
      </CardContent>
    </Card>
  )
}

/** One restaurant's modules (platform administrators). A module the platform does not offer stays off regardless. */
export function RestaurantModulesCard({ restaurant }: { restaurant: Restaurant }) {
  const t = useT()
  const confirm = useConfirm()
  const { user } = useAuth()
  const update = useUpdateRestaurantModules()
  const switches = restaurant.settings?.modules
  const offered = user?.platform.modules ?? MODULE_KEYS

  const change = async (key: ModuleKey, on: boolean) => {
    if (!on) {
      const open = key === "vouchers" && (restaurant.outstanding_balance ?? 0) > 0 ? formatMoney(restaurant.outstanding_balance ?? 0, restaurant.currency) : ""
      const ok = await confirm({
        title: t("admin.modules.restaurantOffTitle", { module: t(LABEL[key]), restaurant: restaurant.name }),
        description: open ? t("admin.modules.openVouchersWarning", { amount: open }) : t("admin.modules.restaurantOffText"),
        confirmLabel: t("admin.modules.switchOff"),
        destructive: true,
      })
      if (!ok) return
    }
    try {
      await update.mutateAsync({ id: restaurant.id, modules: { [key]: on } })
      toast.success(t("admin.settings.saved"))
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("admin.modules.title")}</CardTitle>
        <CardDescription>{t("admin.modules.restaurantDescription")}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        {!switches ? (
          <Skeleton className="h-24 w-full" />
        ) : (
          MODULE_KEYS.map((key) => (
            <ModuleRow
              key={key}
              module={key}
              checked={switches[key]}
              disabled={update.isPending}
              note={offered.includes(key) ? undefined : t("admin.modules.notOffered")}
              onChange={(on) => void change(key, on)}
            />
          ))
        )}
      </CardContent>
    </Card>
  )
}
