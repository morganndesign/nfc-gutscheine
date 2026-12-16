"use client"

import Link from "next/link"
import { ArrowLeft } from "lucide-react"
import { PageHeader } from "@/components/common/page-header"
import { RequirePermission } from "@/components/layout/auth-guard"
import { ProgramForm } from "@/components/loyalty/program-form"
import { Button } from "@/components/ui/button"
import { useT } from "@/lib/i18n"

export default function NewProgramPage() {
  const t = useT()
  return (
    <RequirePermission permission="loyalty.manage">
      <div className="mx-auto max-w-3xl space-y-6">
        <Button asChild variant="ghost" size="sm" className="-ml-2">
          <Link href="/loyalty">
            <ArrowLeft /> {t("nav.loyalty")}
          </Link>
        </Button>
        <PageHeader title={t("loyalty.program.newTitle")} />
        <ProgramForm />
      </div>
    </RequirePermission>
  )
}
