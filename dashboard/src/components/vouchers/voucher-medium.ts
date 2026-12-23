import type { Voucher, VoucherMedium } from "@/lib/api/types"

/** What the guest shows at the till: the Wallet card, a plastic card or the printed QR code. */
export function voucherMedium(voucher: Pick<Voucher, "media">): VoucherMedium {
  const active = (voucher.media ?? []).filter((m) => m.status === "active")
  return active.find((m) => m.type !== "printable_qr")?.type ?? "printable_qr"
}
