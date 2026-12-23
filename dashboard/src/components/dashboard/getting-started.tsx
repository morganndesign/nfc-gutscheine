"use client"

import Link from "next/link"
import { ArrowRight, QrCode, Settings2, Ticket, Users } from "lucide-react"
import type { LucideIcon } from "lucide-react"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { featureHidden } from "@/components/layout/nav"
import { useAuth } from "@/lib/auth"
import type { Permission } from "@/lib/api/types"
import { useT } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

const STEPS: { title: MessageKey; description: MessageKey; href: string; icon: LucideIcon; permission: Permission }[] = [
  { title: "gettingStarted.rules.title", description: "gettingStarted.rules.description", href: "/settings", icon: Settings2, permission: "settings.manage" },
  { title: "gettingStarted.team.title", description: "gettingStarted.team.description", href: "/team", icon: Users, permission: "users.manage" },
  { title: "gettingStarted.sell.title", description: "gettingStarted.sell.description", href: "/vouchers/new", icon: Ticket, permission: "vouchers.sell" },
  { title: "gettingStarted.waiter.title", description: "gettingStarted.waiter.description", href: "/waiter", icon: QrCode, permission: "vouchers.redeem" },
]

/** Shown on the dashboard of a brand-new restaurant until the first voucher has been sold. */
export function GettingStarted() {
  const { can, user } = useAuth()
  const t = useT()
  // The browser till is a leftover the platform may hide (decision 2026-12-19).
  const steps = STEPS.filter((s) => can(s.permission) && !(s.href === "/waiter" && featureHidden(user, "web_till")))
  if (!steps.length) return null

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("gettingStarted.title")}</CardTitle>
        <CardDescription>{t("gettingStarted.description")}</CardDescription>
      </CardHeader>
      <CardContent>
        <ol className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          {steps.map((step) => (
            <li key={step.href}>
              <Link
                href={step.href}
                className="group bg-field hover:bg-muted/60 focus-visible:ring-ring/50 flex h-full items-start gap-3 rounded-xl border p-4 transition-colors outline-none focus-visible:ring-[3px]"
              >
                <span className="bg-muted text-foreground flex size-10 shrink-0 items-center justify-center rounded-full" aria-hidden>
                  <step.icon className="size-5" />
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block text-sm font-medium">{t(step.title)}</span>
                  <span className="text-muted-foreground mt-0.5 block text-xs">{t(step.description)}</span>
                </span>
                <ArrowRight className="text-muted-foreground mt-2 size-4 shrink-0 transition-transform group-hover:translate-x-0.5" aria-hidden />
              </Link>
            </li>
          ))}
        </ol>
      </CardContent>
    </Card>
  )
}
