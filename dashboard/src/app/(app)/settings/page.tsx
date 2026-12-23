"use client"

import { useState } from "react"
import { PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { RequirePermission } from "@/components/layout/auth-guard"
import { OnlineShopSettings } from "@/components/online/online-shop-settings"
import { PosSystemsSettings } from "@/components/pos/pos-systems-settings"
import { ApiTokens } from "@/components/settings/api-tokens"
import { VoucherDesignForm } from "@/components/settings/voucher-design-form"
import { VoucherSettingsForm } from "@/components/settings/voucher-settings-form"
import { NotificationTemplates } from "@/components/settings/notification-templates"
import { RestaurantProfileForm } from "@/components/settings/restaurant-profile-form"
import { Skeleton } from "@/components/ui/skeleton"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { useRestaurantSettings } from "@/lib/api/hooks"
import { featureHidden } from "@/components/layout/nav"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

function SettingsContent() {
  const t = useT()
  const { can, user } = useAuth()
  const { data, error, refetch } = useRestaurantSettings()
  // Leftovers of the voucher-only system the platform may hide (decision 2026-12-19); nothing is deleted.
  const showOnline = !featureHidden(user, "online_shop")
  const showPos = !featureHidden(user, "pos")
  const showApi = can("api_tokens.manage") && !featureHidden(user, "api")
  // Back from Stripe's onboarding (/settings?tab=online&stripe=return), or a link to one tab.
  const [requestedTab] = useState(() => (typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("tab") : null) ?? "vouchers")
  const hiddenTab = (requestedTab === "online" && !showOnline) || (requestedTab === "pos" && !showPos) || (requestedTab === "api" && !showApi)
  const initialTab = hiddenTab ? "vouchers" : requestedTab

  return (
    <div className="space-y-6">
      <PageHeader title={t("settingsPage.title")} description={t("insights.settings.text")} />
      {error && !data ? (
        <QueryError error={error} onRetry={() => void refetch()} />
      ) : !data ? (
        <Skeleton className="h-96 w-full rounded-2xl" />
      ) : (
        <Tabs defaultValue={initialTab} className="[&_[data-slot=tabs-content]]:text-base">
          <TabsList className="h-auto flex-wrap shadow-none">
            <TabsTrigger value="vouchers">{t("settingsPage.tabVouchers")}</TabsTrigger>
            <TabsTrigger value="design">{t("design.tab")}</TabsTrigger>
            <TabsTrigger value="restaurant">{t("settingsPage.tabRestaurant")}</TabsTrigger>
            <TabsTrigger value="emails">{t("settingsPage.tabEmails")}</TabsTrigger>
            {showOnline ? <TabsTrigger value="online">{t("online.tab")}</TabsTrigger> : null}
            {showPos ? <TabsTrigger value="pos">{t("pos.tab")}</TabsTrigger> : null}
            {showApi ? <TabsTrigger value="api">{t("settingsPage.tabApi")}</TabsTrigger> : null}
          </TabsList>
          <TabsContent value="vouchers" className="max-w-5xl">
            {data.settings ? <VoucherSettingsForm settings={data.settings} /> : null}
          </TabsContent>
          <TabsContent value="design">{data.settings ? <VoucherDesignForm settings={data.settings} /> : null}</TabsContent>
          <TabsContent value="restaurant">
            <RestaurantProfileForm restaurant={data} />
          </TabsContent>
          <TabsContent value="emails" className="max-w-5xl">
            <NotificationTemplates />
          </TabsContent>
          {showOnline ? (
            <TabsContent value="online" className="max-w-5xl">
              <OnlineShopSettings />
            </TabsContent>
          ) : null}
          {showPos ? (
            <TabsContent value="pos" className="max-w-5xl">
              <PosSystemsSettings />
            </TabsContent>
          ) : null}
          {showApi ? (
            <TabsContent value="api" className="max-w-5xl">
              <ApiTokens />
            </TabsContent>
          ) : null}
        </Tabs>
      )}
    </div>
  )
}

export default function SettingsPage() {
  return (
    <RequirePermission permission="settings.manage">
      <SettingsContent />
    </RequirePermission>
  )
}
