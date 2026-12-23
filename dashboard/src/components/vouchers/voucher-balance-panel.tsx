"use client"

import { BalanceSteps } from "@/components/design/charts"
import { Panel } from "@/components/design/panel"
import { transactionLabelKey } from "@/components/vouchers/transaction-type"
import { Skeleton } from "@/components/ui/skeleton"
import { useVoucherHistory } from "@/lib/api/hooks"
import type { TransactionType, Voucher } from "@/lib/api/types"
import { formatDate } from "@/lib/format"
import { formatMoney, formatSignedMoney } from "@/lib/money"
import { useT } from "@/lib/i18n"

/** The balance after each booking since the sale. */
export function VoucherBalancePanel({ voucher }: { voucher: Voucher }) {
  const t = useT()
  const history = useVoucherHistory(voucher.id)
  const points = (history.data ?? [])
    .filter((entry) => entry.kind === "transaction" && entry.balance_after !== null)
    .map((entry) => ({
      key: entry.id,
      at: new Date(entry.created_at).getTime(),
      value: entry.balance_after ?? 0,
      tip: t("insights.voucher.point", {
        date: formatDate(entry.created_at),
        label: t(transactionLabelKey(entry.type as TransactionType)),
        amount: formatSignedMoney(entry.amount ?? 0, voucher.currency),
        balance: formatMoney(entry.balance_after, voucher.currency),
      }),
    }))
    // The list is newest first; entries of the same second keep their order.
    .reverse()
    .sort((a, b) => a.at - b.at)
  return (
    <Panel
      order={1}
      title={
        voucher.total_redeemed > 0
          ? t("insights.voucher.redeemed", { amount: formatMoney(voucher.total_redeemed, voucher.currency) })
          : t("insights.voucher.unused")
      }
      description={t("insights.voucher.since")}
    >
      {history.isLoading ? (
        <Skeleton className="mt-6 h-52 w-full" />
      ) : (
        <BalanceSteps points={points} label={t("insights.voucher.since")} from={formatDate(voucher.created_at)} to={t("insights.today")} />
      )}
    </Panel>
  )
}
