"use client"

import { useState } from "react"
import { AlertTriangle, Loader2, Printer } from "lucide-react"
import { Button } from "@/components/ui/button"
import { Checkbox } from "@/components/ui/checkbox"
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Label } from "@/components/ui/label"
import { Textarea } from "@/components/ui/textarea"
import { GiftLinkShare } from "@/components/gift/gift-link"
import { PrintableVoucherSheet, useVoucherLook } from "@/components/vouchers/printable-voucher-sheet"
import { useReissueQr } from "@/lib/api/hooks"
import { errorMessage } from "@/lib/api/client"
import type { Voucher } from "@/lib/api/types"
import { useConfirm } from "@/components/common/confirm"
import { useT } from "@/lib/i18n"

/** A new QR for a lost or unprinted sheet: the old QR stops at once; the new one is shown once, to print. */
export function ReissueDialog({ voucher, open, onOpenChange }: { voucher: Voucher; open: boolean; onOpenChange: (open: boolean) => void }) {
  const t = useT()
  const confirm = useConfirm()
  const [reason, setReason] = useState("")
  const [error, setError] = useState<string | null>(null)
  const [qrSvg, setQrSvg] = useState<string | null>(null)
  const [giftUrl, setGiftUrl] = useState<string | null>(null)
  const [printed, setPrinted] = useState(false)
  // Audit Q8: the new voucher also goes to the guest by e-mail (only with a guest e-mail on file).
  const guestEmail = voucher.customer?.email ?? null
  const [send, setSend] = useState(false)
  const { ready } = useVoucherLook()
  const mutation = useReissueQr()

  const close = async (o: boolean) => {
    // A new QR that was not printed is lost with the dialog: ask once.
    if (
      !o &&
      qrSvg &&
      !printed &&
      !(await confirm({
        title: t("vouchers.reissue.unprintedTitle"),
        description: t("vouchers.reissue.unprintedDescription"),
        confirmLabel: t("vouchers.reissue.unprintedConfirm"),
        destructive: true,
      }))
    )
      return
    if (!o) {
      setReason("")
      setError(null)
      setQrSvg(null)
      setGiftUrl(null)
      setPrinted(false)
      setSend(false)
    }
    onOpenChange(o)
  }

  return (
    <Dialog open={open} onOpenChange={(o) => void close(o)}>
      <DialogContent className={qrSvg ? "sm:max-w-2xl" : "sm:max-w-md"}>
        <DialogHeader>
          <DialogTitle>{t("vouchers.reissue.title")}</DialogTitle>
          <DialogDescription>{qrSvg ? t("vouchers.reissue.printNow") : t("vouchers.reissue.description")}</DialogDescription>
          {!qrSvg && voucher.media?.some((m) => m.type === "wallet" && m.status === "active") ? (
            <p role="alert" className="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
              {t("vouchers.reissue.offWalletCard")}
            </p>
          ) : null}
        </DialogHeader>
        {qrSvg ? (
          <div className="space-y-4">
            <PrintableVoucherSheet
              qrSvg={qrSvg}
              recipientName={voucher.recipient_name}
              giftMessage={voucher.gift_message}
              expiresAt={voucher.expires_at}
              value={voucher.initial_value}
              currency={voucher.currency}
            />
            {giftUrl ? <GiftLinkShare url={giftUrl} /> : null}
            <div className="flex items-start gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
              <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
              <span>{t("vouchers.reissue.shownOnce")}</span>
            </div>
            <DialogFooter>
              <Button
                disabled={!ready}
                onClick={() => {
                  window.print()
                  setPrinted(true)
                }}
              >
                <Printer /> {t("vouchers.printVoucher")}
              </Button>
            </DialogFooter>
          </div>
        ) : (
          <form method="post"
            className="space-y-4"
            onSubmit={async (e) => {
              e.preventDefault()
              setError(null)
              try {
                const result = await mutation.mutateAsync({ voucherId: voucher.id, reason: reason.trim(), send })
                setQrSvg(result.printable.qr_svg)
                setGiftUrl(result.printable.gift_url ?? null)
                // E-mailed: the guest has it even if nobody prints it now.
                if (send) setPrinted(true)
              } catch (err) {
                setError(errorMessage(err))
              }
            }}
          >
            <div className="space-y-2">
              <Label htmlFor="reissue-reason">{t("vouchers.field.reason")}</Label>
              <Textarea
                id="reissue-reason"
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                maxLength={500}
                placeholder={t("vouchers.reissue.reasonPlaceholder")}
              />
            </div>
            {guestEmail ? (
              <label className="flex items-start gap-2 text-sm">
                <Checkbox checked={send} onCheckedChange={(v) => setSend(v === true)} className="mt-0.5" />
                <span>
                  {t("online.reissue.send")} <span className="text-muted-foreground">({guestEmail})</span>
                </span>
              </label>
            ) : null}
            {error ? <p className="bg-destructive/10 text-destructive rounded-lg px-3 py-2 text-sm">{error}</p> : null}
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => void close(false)}>
                {t("common.cancel")}
              </Button>
              <Button type="submit" disabled={reason.trim().length < 3 || mutation.isPending}>
                {mutation.isPending ? <Loader2 className="animate-spin" /> : null}
                {t("vouchers.reissue.submit")}
              </Button>
            </DialogFooter>
          </form>
        )}
      </DialogContent>
    </Dialog>
  )
}
