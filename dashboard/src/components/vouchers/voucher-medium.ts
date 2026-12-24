import type { Voucher, VoucherMedium } from "@/lib/api/types"
import { featureHidden } from "@/components/layout/nav"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

/** What the guest shows at the till: the Wallet card, a plastic card or the printed QR code. */
export function voucherMedium(voucher: Pick<Voucher, "media">): VoucherMedium {
  const active = (voucher.media ?? []).filter((m) => m.status === "active")
  return active.find((m) => m.type !== "printable_qr")?.type ?? "printable_qr"
}

type MediumSum = { medium: VoucherMedium; vouchers: number; balance: number }

/**
 * The media in words and as a breakdown. While NFC cards are hidden, a voucher on an older one is just a "voucher":
 * its money counts, but neither a label nor a row of its own points to the hidden feature.
 */
export function useMedia(): { label: (medium: VoucherMedium) => string; breakdown: (media: MediumSum[]) => (MediumSum & { label: string })[] } {
  const t = useT()
  const { user } = useAuth()
  const hidden = featureHidden(user, "nfc_cards")
  const label = (medium: VoucherMedium) => t(hidden && medium === "nfc_card" ? "insights.medium.voucher" : `insights.medium.${medium}`)
  const breakdown = (media: MediumSum[]) => {
    const card = hidden ? media.find((m) => m.medium === "nfc_card") : undefined
    if (!card) return media.map((m) => ({ ...m, label: label(m.medium) }))
    // Together with the QR vouchers in one row, so the rows still add up to the total.
    const qr = media.find((m) => m.medium === "printable_qr")
    const vouchers = {
      medium: "printable_qr" as const,
      vouchers: card.vouchers + (qr?.vouchers ?? 0),
      balance: card.balance + (qr?.balance ?? 0),
      label: t("insights.medium.vouchers"),
    }
    return [vouchers, ...media.filter((m) => m !== card && m !== qr).map((m) => ({ ...m, label: label(m.medium) }))].sort((a, b) => b.balance - a.balance)
  }
  return { label, breakdown }
}
