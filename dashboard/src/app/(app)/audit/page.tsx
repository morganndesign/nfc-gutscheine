"use client"

import { useState } from "react"
import { ScrollText } from "lucide-react"
import { PageHeader } from "@/components/common/page-header"
import { QueryError } from "@/components/common/query-error"
import { EmptyState } from "@/components/common/empty-state"
import { PaginationBar } from "@/components/common/pagination-bar"
import { AuditTimeline } from "@/components/common/audit-timeline"
import { ListLoading } from "@/components/common/list-loading"
import { Roll, Split } from "@/components/design/charts"
import { Panel } from "@/components/design/panel"
import type { TagTone } from "@/components/design/tag"
import { RequirePermission } from "@/components/layout/auth-guard"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { useAuditLogs } from "@/lib/api/hooks"
import { useAuditInsights } from "@/lib/api/insights"
import type { AuditInsights } from "@/lib/api/types"
import { auditArea, type AuditArea } from "@/lib/audit"
import { formatNumber } from "@/lib/format"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

const GROUPS: { value: string; label: MessageKey }[] = [
  { value: "all", label: "audit.group.all" },
  { value: "voucher.", label: "audit.group.vouchers" },
  { value: "card.", label: "audit.group.cards" },
  { value: "presentment.", label: "audit.group.scans" },
  { value: "loyalty.", label: "audit.group.loyalty" },
  { value: "transaction.", label: "audit.group.transactions" },
  { value: "auth.", label: "audit.group.signIns" },
  { value: "user.", label: "audit.group.team" },
  { value: "device.", label: "audit.group.devices" },
  { value: "restaurant.", label: "audit.group.settings" },
  { value: "api_token.", label: "audit.group.apiTokens" },
  { value: "customer.", label: "audit.group.customers" },
]

const AREAS: { area: AuditArea; label: MessageKey; tone: TagTone }[] = [
  { area: "team", label: "insights.audit.team", tone: "grn" },
  { area: "vouchers", label: "insights.audit.vouchers", tone: "pri" },
  { area: "loyalty", label: "insights.audit.loyalty", tone: "vio" },
  { area: "other", label: "insights.audit.other", tone: "dim" },
]

function AuditSummary({ data }: { data: AuditInsights }) {
  const t = useT()
  const count = (area: AuditArea) => Object.entries(data.areas).reduce((sum, [prefix, n]) => sum + (auditArea(prefix) === area ? n : 0), 0)
  return (
    <Panel className="gx-c4 gx-w self-start" title={t("insights.audit.title")} description={t("insights.audit.text")}>
      <div className="my-4">
        <Roll value={formatNumber(data.total)} />
      </div>
      <Split
        parts={AREAS.map(({ area, label, tone }) => ({ key: area, label: t(label), value: count(area), figure: formatNumber(count(area)), tone })).filter(
          (part) => part.value > 0 || part.key !== "other",
        )}
      />
    </Panel>
  )
}

function AuditContent() {
  const t = useT()
  const [group, setGroup] = useState("all")
  const insights = useAuditInsights()
  const [page, setPage] = useState(1)
  const { data, isLoading, error, refetch } = useAuditLogs({ action: group === "all" ? undefined : group, page })

  return (
    <div className="space-y-6">
      <PageHeader
        title={t("nav.audit")}
        description={t("audit.description")}
        actions={
          <Select value={group} onValueChange={(v) => (setGroup(v), setPage(1))}>
            <SelectTrigger className="w-56" aria-label={t("audit.filter")}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {GROUPS.map((g) => (
                <SelectItem key={g.value} value={g.value}>
                  {t(g.label)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        }
      />
      <div className="gx-grid">
        {insights.data ? <AuditSummary data={insights.data} /> : null}
        <Panel order={1} className={insights.data ? "gx-c8 gx-w !pt-0" : "gx-c12 !pt-0"}>
          {isLoading ? (
            <ListLoading rows={8} />
          ) : error && !data ? (
            <QueryError error={error} onRetry={() => void refetch()} />
          ) : data?.data.length ? (
            <>
              <AuditTimeline logs={data.data} />
              <PaginationBar page={data.meta} onPageChange={setPage} />
            </>
          ) : (
            <EmptyState icon={ScrollText} title={t("audit.empty")} />
          )}
        </Panel>
      </div>
    </div>
  )
}

export default function AuditPage() {
  return (
    <RequirePermission permission="audit.view">
      <AuditContent />
    </RequirePermission>
  )
}
