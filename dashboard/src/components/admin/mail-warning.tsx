"use client"

import Link from "next/link"
import { MailWarning as MailWarningIcon } from "lucide-react"
import { useMailStatus } from "@/lib/api/hooks"
import { useT } from "@/lib/i18n"

/**
 * Shown on the platform pages while e-mails are not delivered (MAIL_MAILER=log): invitations, password
 * links and voucher e-mails would silently go to the log only.
 */
export function MailWarning({ showLink = true }: { showLink?: boolean }) {
  const t = useT()
  const { data } = useMailStatus()
  if (!data || data.delivers) return null

  return (
    // Darker reds than the "destructive" token: readable (WCAG AA) on the tinted background.
    <div role="alert" className="bg-destructive/10 text-red-ink flex gap-3 rounded-2xl p-4 text-sm">
      <MailWarningIcon className="mt-0.5 size-4 shrink-0" />
      <div className="space-y-1">
        <p className="font-medium">{t("admin.mail.notDelivered")}</p>
        <p>{t("admin.mail.problem", { mailer: data.mailer })}</p>
        {showLink ? (
          <Link href="/admin/settings" className="underline underline-offset-2">
            {t("admin.mail.check")}
          </Link>
        ) : null}
      </div>
    </div>
  )
}
