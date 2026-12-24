import type { Voucher, VoucherMedium } from "@/lib/api/types"
import { featureHidden } from "@/components/layout/nav"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

/** What the guest shows at the till: the Wallet card, a plastic card or the printed QR code. */
export function voucherMedium(voucher: Pick<Voucher, "media">): VoucherMedium {
  const active = (voucher.media ?? []).filter((m) => m.status === "active")
  return active.find((m) => m.type !== "printable_qr")?.type ?? "printable_qr"
}

/** The medium in words. While NFC cards are hidden, a voucher on an older one is on a "plastic card": nobody meets "NFC". */
export function useMediumLabel(): (medium: VoucherMedium) => string {
  const t = useT()
  const { user } = useAuth()
  return (medium) => t(medium === "nfc_card" && featureHidden(user, "nfc_cards") ? "insights.medium.plastic" : `insights.medium.${medium}`)
}
