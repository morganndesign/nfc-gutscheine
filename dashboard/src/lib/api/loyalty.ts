"use client"

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { api } from "@/lib/api/client"
import { keys } from "@/lib/api/query-keys"
import type {
  LoyaltyCard,
  LoyaltyEvent,
  LoyaltyMessage,
  LoyaltyMessageAudience,
  LoyaltyMessages,
  LoyaltyOverview,
  LoyaltyProgram,
  LoyaltyProgramType,
  LoyaltyReward,
  OneCardView,
  Paginated,
} from "@/lib/api/types"

/** Loyalty (decision 2026-12-16): programs, member cards and the till. */

export interface ProgramInput {
  type?: LoyaltyProgramType
  name?: string
  description?: string | null
  stamps_required?: number
  points_per_unit?: number
  welcome_bonus?: number
  color?: string
  join_enabled?: boolean
  ask_phone?: boolean
  ask_birthday?: boolean
  terms?: string | null
  birthday_message?: string | null
  winback_message?: string | null
  winback_days?: number
  location_lat?: number | null
  location_lng?: number | null
  location_text?: string | null
  text_color?: string | null
  stamp_color?: string | null
  show_name?: boolean
  logo_scale?: number
  strip_position?: number
  info_reservation_url?: string | null
  info_phone?: string | null
  info_email?: string | null
  info_website?: string | null
  info_address?: string | null
  info_hours?: string | null
  info_privacy_url?: string | null
  info_menu_url?: string | null
  info_review_url?: string | null
  info_instagram_url?: string | null
  info_facebook_url?: string | null
  info_tiktok_url?: string | null
  rewards?: { name: string; description?: string | null; cost: number }[]
}

export interface RewardInput {
  name?: string
  description?: string | null
  cost?: number
  active?: boolean
}

/** A booked stamp, points or reward, with the card as it is now. */
export interface LoyaltyResult {
  data: LoyaltyEvent
  card: LoyaltyCard
  /** One card for everything: all the guest's programs and the money, as they are now; null when off. */
  one_card?: OneCardView | null
}

/** The overview's loyalty figures; refreshes every minute like the voucher figures. */
export function useLoyaltyOverview(days: 7 | 30 | 90, enabled = true) {
  return useQuery({
    queryKey: [...keys.dashboard, "loyalty", days],
    queryFn: async () => (await api<{ data: LoyaltyOverview }>("/dashboard/loyalty", { query: { days } })).data,
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
    enabled,
  })
}

export function useLoyaltyPrograms(enabled = true) {
  return useQuery({
    queryKey: keys.loyaltyPrograms,
    queryFn: async () => (await api<{ data: LoyaltyProgram[] }>("/loyalty/programs")).data,
    enabled,
  })
}

export function useLoyaltyProgram(id: string) {
  return useQuery({
    queryKey: [...keys.loyaltyPrograms, id],
    queryFn: async () => (await api<{ data: LoyaltyProgram }>(`/loyalty/programs/${id}`)).data,
    enabled: id !== "",
  })
}

export function useSaveProgram() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, input }: { id?: string; input: ProgramInput }) =>
      id
        ? api<{ data: LoyaltyProgram }>(`/loyalty/programs/${id}`, { method: "PATCH", body: input })
        : api<{ data: LoyaltyProgram }>("/loyalty/programs", { method: "POST", body: input }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyalty }),
  })
}

export type ProgramImageKind = "logo" | "strip" | "stamp" | "icon"

/** Upload (a PNG or JPEG file) or remove (null) a picture of the program's Wallet pass. */
export function useProgramImage() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, kind, file }: { id: string; kind: ProgramImageKind; file: File | null }) => {
      if (file === null) return api<{ data: LoyaltyProgram }>(`/loyalty/programs/${id}/images/${kind}`, { method: "DELETE" })
      const body = new FormData()
      body.append("image", file)
      return api<{ data: LoyaltyProgram }>(`/loyalty/programs/${id}/images/${kind}`, { method: "POST", body })
    },
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyalty }),
  })
}

export function useArchiveProgram() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => api<{ data: LoyaltyProgram }>(`/loyalty/programs/${id}/archive`, { method: "POST" }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyalty }),
  })
}

export function useSaveReward() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ programId, id, input }: { programId: string; id?: string; input: RewardInput }) =>
      id
        ? api<{ data: LoyaltyReward }>(`/loyalty/rewards/${id}`, { method: "PATCH", body: input })
        : api<{ data: LoyaltyReward }>(`/loyalty/programs/${programId}/rewards`, { method: "POST", body: input }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyaltyPrograms }),
  })
}

export function useDeleteReward() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => api<void>(`/loyalty/rewards/${id}`, { method: "DELETE" }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyaltyPrograms }),
  })
}

export function useLoyaltyCards(filters: { search?: string; programId?: string; status?: string }, page: number) {
  return useQuery({
    queryKey: [...keys.loyaltyCards, filters, page],
    queryFn: () =>
      api<Paginated<LoyaltyCard>>("/loyalty/cards", {
        query: { page, per_page: 25, search: filters.search || undefined, program_id: filters.programId, status: filters.status },
      }),
    placeholderData: keepPreviousData,
  })
}

export function useLoyaltyCard(id: string) {
  return useQuery({
    queryKey: [...keys.loyaltyCards, id],
    queryFn: () => api<{ data: LoyaltyCard; events: LoyaltyEvent[] }>(`/loyalty/cards/${id}`),
    enabled: id !== "",
  })
}

export function useEnrollGuest() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (input: { program_id: string; first_name: string; last_name?: string; email: string; phone?: string }) =>
      api<{ data: LoyaltyCard }>("/loyalty/cards", { method: "POST", body: input }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyalty }),
  })
}

export function useAdjustCard() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, amount, reason, idempotencyKey }: { id: string; amount: number; reason: string; idempotencyKey: string }) =>
      api<LoyaltyResult>(`/loyalty/cards/${id}/adjust`, { method: "POST", body: { amount, reason }, idempotencyKey }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyaltyCards }),
  })
}

export function useCardStatus() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, block, reason }: { id: string; block: boolean; reason?: string }) =>
      api<{ data: LoyaltyCard }>(`/loyalty/cards/${id}/${block ? "block" : "unblock"}`, { method: "POST", body: { reason } }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyaltyCards }),
  })
}

export function useSendCardLink() {
  return useMutation({
    mutationFn: (id: string) => api<{ message: string }>(`/loyalty/cards/${id}/link`, { method: "POST" }),
  })
}

/** The till: look a scanned card up. */
export function useScanCard() {
  return useMutation({
    mutationFn: (code: string) => api<{ data: LoyaltyCard; one_card?: OneCardView | null }>("/loyalty/scan", { method: "POST", body: { code } }),
  })
}

export function useEarn() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({
      code,
      count,
      spend,
      programId,
      idempotencyKey,
    }: {
      code: string
      count?: number
      spend?: number
      programId?: string
      idempotencyKey: string
    }) => api<LoyaltyResult>("/loyalty/earn", { method: "POST", body: { code, count, spend, program_id: programId }, idempotencyKey }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyaltyCards }),
  })
}

export function useRedeemReward() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ code, rewardId, programId, idempotencyKey }: { code: string; rewardId: string; programId?: string; idempotencyKey: string }) =>
      api<LoyaltyResult>("/loyalty/redeem", { method: "POST", body: { code, reward_id: rewardId, program_id: programId }, idempotencyKey }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: keys.loyaltyCards }),
  })
}

/** Messages to the members of a program (on their Wallet pass), with how many each audience reaches. */
export function useLoyaltyMessages(programId: string) {
  return useQuery({
    queryKey: [...keys.loyaltyPrograms, programId, "messages"],
    queryFn: () => api<LoyaltyMessages>(`/loyalty/programs/${programId}/messages`),
    enabled: programId !== "",
  })
}

export function useSendLoyaltyMessage() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ programId, body, audience }: { programId: string; body: string; audience: LoyaltyMessageAudience }) =>
      api<{ data: LoyaltyMessage }>(`/loyalty/programs/${programId}/messages`, { method: "POST", body: { body, audience } }),
    onSuccess: (_r, v) => void qc.invalidateQueries({ queryKey: [...keys.loyaltyPrograms, v.programId, "messages"] }),
  })
}

// ---------------------------------------------------------------- one card for everything (trial, decision 2026-12-18)

export interface OneCardAnswer<T> {
  data: T
  one_card: OneCardView | null
}

/** The owner's switch: money and all programs on one Wallet card. Off, cards work exactly as before. */
export function useOneCardSetting() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (enabled: boolean) => api<{ data: unknown }>("/loyalty/one-card", { method: "PUT", body: { enabled } }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: keys.session })
      void qc.invalidateQueries({ queryKey: keys.settings })
    },
  })
}

export function useOneCardTopUp() {
  return useMutation({
    mutationFn: ({
      code,
      amount,
      payment,
      idempotencyKey,
    }: {
      code: string
      amount: number
      payment: { method: string; reference?: string | null; reason?: string | null }
      idempotencyKey: string
    }) =>
      api<OneCardAnswer<{ amount: number; replayed: boolean }>>("/loyalty/one-card/top-up", {
        method: "POST",
        body: { code, amount, payment },
        idempotencyKey,
      }),
  })
}

export function useOneCardPay() {
  return useMutation({
    mutationFn: ({ code, amount, idempotencyKey }: { code: string; amount: number; idempotencyKey: string }) =>
      api<OneCardAnswer<{ paid: number; bookings: number }>>("/loyalty/one-card/pay", { method: "POST", body: { code, amount }, idempotencyKey }),
  })
}

export function useOneCardAddVoucher() {
  return useMutation({
    mutationFn: ({ code, voucherCode }: { code: string; voucherCode: string }) =>
      api<OneCardAnswer<{ voucher_number: string; balance: number }>>("/loyalty/one-card/add-voucher", {
        method: "POST",
        body: { code, voucher_code: voucherCode },
      }),
  })
}
