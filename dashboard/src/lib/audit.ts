import { tr } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"

// Human wording for audit events (in the UI language), shared by the audit log and the voucher history.

/**
 * Every audit action the backend writes (keep complete: `grep -rn "audit->log(" backend/app`). Translated as
 * `audit.action.<action>`.
 */
const ACTIONS = new Set([
  "loyalty.adjusted",
  "loyalty.card_blocked",
  "loyalty.card_created",
  "loyalty.card_link_renewed",
  "loyalty.card_unblocked",
  "loyalty.earned",
  "loyalty.message_sent",
  "loyalty.program_archived",
  "loyalty.program_created",
  "loyalty.program_image_removed",
  "loyalty.program_image_updated",
  "loyalty.program_updated",
  "loyalty.redeemed",
  "loyalty.reward_created",
  "loyalty.reward_deleted",
  "loyalty.reward_updated",
  "loyalty.scan_failed",
  "settings.one_card",
  "restaurant.modules_updated",
  "voucher.added_to_card",
  "voucher.gift_added",
  "voucher.card_picked_up",
  "online.account_connected",
  "online.account_disconnected",
  "online.order_paid",
  "online.shop_updated",
  "api_token.created",
  "api_token.revoked",
  "auth.login",
  "auth.logout",
  "auth.failed",
  "auth.locked",
  "auth.locked_attempt",
  "auth.access_revoked",
  "auth.login_code_console",
  "auth.device_token_issued",
  "auth.password_reset",
  "card.order_accepted",
  "card.order_declined",
  "card.order_requested",
  "card.replaced",
  "customer.anonymized",
  "customer.created",
  "customer.updated",
  "device.registered",
  "device.restored",
  "device.revoked",
  "device.updated",
  "medium.issued",
  "medium.revoked",
  "notification_template.updated",
  "presentment.failed",
  "presentment.rejected",
  "platform.mail_test",
  "restaurant.archived",
  "restaurant.created",
  "restaurant.deleted",
  "restaurant.owner_invited",
  "restaurant.reactivated",
  "restaurant.restored",
  "restaurant.settings_updated",
  "restaurant.logo_updated",
  "restaurant.logo_removed",
  "restaurant.suspended",
  "restaurant.updated",
  "security_alert.acknowledged",
  "system_setting.updated",
  "transaction.reversed",
  "user.activated",
  "user.created",
  "user.deactivated",
  "user.invitation_accepted",
  "user.invitation_resent",
  "user.password_changed",
  "user.password_reset_sent",
  "user.profile_updated",
  "user.updated",
  "user.loyalty_allowed",
  "user.loyalty_revoked",
  "user.selling_allowed",
  "user.selling_revoked",
  "voucher.blocked",
  "voucher.expired",
  "voucher.qr_reissued",
  "voucher.redeemed",
  "voucher.refunded",
  "voucher.reinstated",
  "voucher.reloaded",
  "voucher.sale_cancelled",
  "voucher.sold",
  "voucher.unblocked",
  "voucher.updated",
])

/** Prefix of the action → category key (`audit.category.<key>`). */
const CATEGORIES: Record<string, string> = {
  api_token: "api_token",
  auth: "auth",
  card: "card",
  customer: "customer",
  device: "device",
  medium: "voucher",
  presentment: "voucher",
  voucher: "voucher",
  notification_template: "notification_template",
  loyalty: "loyalty",
  online: "online",
  platform: "platform",
  restaurant: "restaurant",
  security_alert: "security_alert",
  settings: "restaurant",
  system_setting: "platform",
  transaction: "transaction",
  user: "user",
}

/** Events an owner should notice: possible fraud or lock-outs. */
const ALERTS = new Set(["auth.locked", "auth.login_code_console", "auth.locked_attempt", "presentment.failed", "presentment.rejected"])

export function auditLabel(action: string): string {
  if (ACTIONS.has(action)) return tr(`audit.action.${action}` as MessageKey)
  const words = (action.split(".").slice(1).join(" ") || action).replace(/_/g, " ")
  return words.charAt(0).toUpperCase() + words.slice(1)
}

export function auditCategory(action: string): string {
  const key = action.split(".")[0] ?? ""
  const category = CATEGORIES[key]
  return category ? tr(`audit.category.${category}` as MessageKey) : key.replace(/_/g, " ")
}

export function isAuditAlert(action: string): boolean {
  return ALERTS.has(action)
}

export type AuditArea = "team" | "vouchers" | "loyalty" | "other"

const AREAS: Record<string, AuditArea> = {
  auth: "team",
  user: "team",
  device: "team",
  api_token: "team",
  security_alert: "team",
  voucher: "vouchers",
  card: "vouchers",
  medium: "vouchers",
  presentment: "vouchers",
  transaction: "vouchers",
  online: "vouchers",
  loyalty: "loyalty",
}

/** The four areas the log is summed up in; takes an action or just its prefix. */
export function auditArea(action: string): AuditArea {
  return AREAS[action.split(".")[0] ?? ""] ?? "other"
}
