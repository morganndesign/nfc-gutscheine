"use client"

import { Loader2 } from "lucide-react"
import { toast } from "sonner"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Label } from "@/components/ui/label"
import { Skeleton } from "@/components/ui/skeleton"
import { Switch } from "@/components/ui/switch"
import { useSystemSettings, useUpdateSystemSettings } from "@/lib/api/hooks"
import { errorMessage } from "@/lib/api/client"
import { HIDDEN_FEATURE_KEYS, type HiddenFeatureKey } from "@/lib/api/types"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

/**
 * Leftover features of the voucher-only system (decision 2026-12-19). A switch that is on shows the feature; off
 * hides its menu entry and settings tab for everyone. The server setting is `hidden.<feature>`, so it is inverted
 * here. Nothing is deleted or refused.
 */
export function HiddenFeaturesCard() {
  const t = useT()
  const { data } = useSystemSettings()
  const update = useUpdateSystemSettings()
  const rows = HIDDEN_FEATURE_KEYS.flatMap((key) => {
    const setting = data?.find((s) => s.key === `hidden.${key}`)
    return setting ? [{ key, hidden: Boolean(setting.value) }] : []
  })

  const change = async (key: HiddenFeatureKey, shown: boolean) => {
    try {
      await update.mutateAsync([{ key: `hidden.${key}`, value: !shown }])
      toast.success(t("admin.settings.saved"))
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }

  if (data && !rows.length) return null

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("admin.hidden.title")}</CardTitle>
        <CardDescription>{t("admin.hidden.description")}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        {!data ? (
          <Skeleton className="h-24 w-full" />
        ) : (
          rows.map(({ key, hidden }) => (
            <div key={key} className="flex items-start justify-between gap-4">
              <div className="space-y-1">
                <Label htmlFor={`feature-${key}`}>{t(`admin.hidden.${key}` as MessageKey)}</Label>
                <p className="text-muted-foreground text-xs">{t(`admin.hidden.${key}Hint` as MessageKey)}</p>
              </div>
              <Switch id={`feature-${key}`} checked={!hidden} disabled={update.isPending} onCheckedChange={(on) => void change(key, on)} />
            </div>
          ))
        )}
        {update.isPending ? <Loader2 className="text-muted-foreground size-4 animate-spin" /> : null}
      </CardContent>
    </Card>
  )
}
