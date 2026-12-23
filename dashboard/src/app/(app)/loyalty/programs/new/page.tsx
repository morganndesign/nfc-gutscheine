"use client"

import { BackLink, PageHeader } from "@/components/common/page-header"
import { RequirePermission } from "@/components/layout/auth-guard"
import { ProgramForm } from "@/components/loyalty/program-form"
import { useT } from "@/lib/i18n"

export default function NewProgramPage() {
  const t = useT()
  return (
    <RequirePermission permission="loyalty.manage">
      <div className="mx-auto max-w-3xl space-y-6">
        <PageHeader back={<BackLink href="/loyalty">{t("nav.loyalty")}</BackLink>} title={t("loyalty.program.newTitle")} />
        <ProgramForm />
      </div>
    </RequirePermission>
  )
}
