"use client"

import { keepPreviousData, useQuery } from "@tanstack/react-query"
import { api } from "@/lib/api/client"
import type { TransactionFilters } from "@/lib/api/hooks"
import { keys } from "@/lib/api/query-keys"
import type { AuditInsights, CustomerInsights, LoyaltyInsights, OverviewInsights, TeamInsights, TransactionSummary, VoucherInsights } from "@/lib/api/types"

/** The figures behind the charts (redesign 2026-12-22). Each key sits under the key of what it counts, so a booking refreshes it. */

export function useOverviewInsights(days: 7 | 30 | 90, enabled = true) {
  return useQuery({
    queryKey: [...keys.dashboard, "insights", days],
    queryFn: async () => (await api<{ data: OverviewInsights }>("/insights/overview", { query: { days } })).data,
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
    enabled,
  })
}

export function useVoucherInsights(enabled = true) {
  return useQuery({
    queryKey: [...keys.vouchers, "insights"],
    queryFn: async () => (await api<{ data: VoucherInsights }>("/insights/vouchers")).data,
    enabled,
  })
}

export function useTransactionSummary(filters: Pick<TransactionFilters, "type" | "search" | "from" | "to">) {
  return useQuery({
    queryKey: [...keys.transactions, "summary", filters],
    queryFn: async () => (await api<{ data: TransactionSummary }>("/transactions/summary", { query: { ...filters } })).data,
    placeholderData: keepPreviousData,
  })
}

export function useCustomerInsights(enabled = true) {
  return useQuery({
    queryKey: [...keys.loyalty, "guests"],
    queryFn: async () => (await api<{ data: CustomerInsights }>("/insights/customers")).data,
    enabled,
  })
}

export function useLoyaltyInsights(programId?: string, enabled = true) {
  return useQuery({
    queryKey: [...keys.loyalty, "insights", programId ?? "all"],
    queryFn: async () => (await api<{ data: LoyaltyInsights }>("/insights/loyalty", { query: { program_id: programId } })).data,
    placeholderData: keepPreviousData,
    enabled,
  })
}

export function useTeamInsights() {
  return useQuery({
    queryKey: [...keys.users, "insights"],
    queryFn: async () => (await api<{ data: TeamInsights }>("/insights/team")).data,
  })
}

export function useDeviceInsights() {
  return useQuery({
    queryKey: [...keys.devices, "insights"],
    queryFn: async () => (await api<{ data: { id: string; bookings: number }[] }>("/insights/devices")).data,
  })
}

export function useAuditInsights() {
  return useQuery({
    queryKey: [...keys.audit, "insights"],
    queryFn: async () => (await api<{ data: AuditInsights }>("/insights/audit")).data,
  })
}
