"use client"

import { useState } from "react"
import { ChevronRight, CreditCard, Send, Settings, ShieldAlert, Star, Users } from "lucide-react"
import { AuditDetails } from "@/components/common/audit-table"
import { IconChip, type TagTone } from "@/components/design/tag"
import type { AuditLog } from "@/lib/api/types"
import { auditArea, auditCategory, auditLabel, isAuditAlert, type AuditArea } from "@/lib/audit"
import { byDay, dayTitle } from "@/lib/day-title"
import { formatTime } from "@/lib/format"
import { useT } from "@/lib/i18n"
import { cn } from "@/lib/utils"

const LOOK: Record<AuditArea, { tone: TagTone; icon: typeof Users }> = {
  team: { tone: "grn", icon: Users },
  vouchers: { tone: "pri", icon: CreditCard },
  loyalty: { tone: "vio", icon: Star },
  other: { tone: "dim", icon: Settings },
}

/** The log as a timeline per day; a tap opens what changed. */
export function AuditTimeline({ logs }: { logs: AuditLog[] }) {
  const t = useT()
  const [open, setOpen] = useState<string | null>(null)
  return byDay(logs).map(({ day, rows }) => (
    <section key={day}>
      <h2 className="pt-6 pb-1 text-sm font-medium">{dayTitle(t, day)}</h2>
      <ul>
        {rows.map((log, i) => {
          const alert = isAuditAlert(log.action)
          const look = LOOK[auditArea(log.action)]
          const Icon = alert ? ShieldAlert : log.action === "loyalty.message_sent" ? Send : look.icon
          const expanded = open === log.id
          return (
            <li key={log.id} className="relative">
              {i < rows.length - 1 ? <span aria-hidden className="bg-border absolute top-13 bottom-[-8px] left-5 w-0.5 -translate-x-1/2" /> : null}
              <button
                type="button"
                aria-expanded={expanded}
                onClick={() => setOpen(expanded ? null : log.id)}
                className="hover:bg-field focus-visible:ring-ring/50 -mx-2 flex w-[calc(100%+16px)] cursor-pointer items-center gap-4 rounded-xl px-2 py-2 text-left outline-none focus-visible:ring-3"
              >
                <IconChip tone={alert ? "red" : look.tone}>
                  <Icon className="size-5" />
                </IconChip>
                <span className="min-w-0 flex-1">
                  <span className={cn("block font-medium", alert && "text-destructive")}>
                    {auditLabel(log.action)}
                    {alert ? <span className="sr-only"> ({t("audit.securityAlert")})</span> : null}
                  </span>
                  <span className="text-muted-foreground block text-xs">
                    {[formatTime(log.created_at), log.user?.name ?? t("audit.system"), auditCategory(log.action)].join(", ")}
                  </span>
                </span>
                {log.ip_address ? <span className="text-muted-foreground font-mono text-xs max-md:hidden">{log.ip_address}</span> : null}
                <ChevronRight className={cn("text-muted-foreground size-5 shrink-0 transition-transform", expanded && "rotate-90")} aria-hidden />
              </button>
              {expanded ? (
                <div className="bg-background relative my-2 ml-14 rounded-2xl p-4">
                  <AuditDetails log={log} />
                </div>
              ) : null}
            </li>
          )
        })}
      </ul>
    </section>
  ))
}
