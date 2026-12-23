// Types mirror the Laravel API resources (backend/app/Http/Resources). Money = integer minor units (cents).

export type VoucherStatus = "active" | "blocked" | "expired" | "refunded"
/** card: spent only with its NTAG 424 DNA card; digital: spent only with its QR (decision 26). */
export type VoucherKind = "card" | "digital"
export type TransactionType = "issue" | "redemption" | "reload" | "reversal" | "refund"
export type PaymentMethod = "cash" | "card_terminal" | "bank_transfer" | "complimentary" | "online"
/** What a person records at the till or in the dashboard; `online` is booked by the payment provider only. */
export type TillPaymentMethod = Exclude<PaymentMethod, "online">
export type RoleSlug = "platform_admin" | "owner" | "manager" | "waiter"

export type Permission =
  | "dashboard.view"
  | "vouchers.view"
  | "vouchers.sell"
  | "vouchers.sell_complimentary"
  | "vouchers.update"
  | "vouchers.redeem"
  | "vouchers.reload"
  | "vouchers.block"
  | "vouchers.unblock"
  | "vouchers.expire"
  | "vouchers.reinstate"
  | "vouchers.export"
  | "vouchers.refund"
  | "vouchers.cancel_sale"
  | "vouchers.reissue"
  | "cards.view"
  | "cards.receive"
  | "cards.bind"
  | "cards.manage"
  | "cards.replace_lost"
  | "transactions.view"
  | "transactions.reverse"
  | "transactions.reverse_own_reload"
  | "transactions.export"
  | "customers.view"
  | "customers.manage"
  | "loyalty.view"
  | "loyalty.stamp"
  | "loyalty.manage"
  | "users.view"
  | "users.manage"
  | "devices.view"
  | "devices.manage"
  | "settings.manage"
  | "api_tokens.manage"
  | "audit.view"
  | "platform.restaurants.manage"
  | "platform.settings.manage"
  | "platform.audit.view"
  | "platform.cards.personalize"
  | "platform.cards.manage"

export type VoucherTemplate = "classic" | "minimal" | "bold" | "elegant"
export type VoucherFormat = "a4" | "a5" | "a6"

export interface VoucherDesignSettings {
  template: VoucherTemplate
  format: VoucherFormat
  accent_color: string
  headline: string | null
  message: string | null
}

/** Product modules (decision 2026-12-16): each one can be switched off for the platform or for one restaurant. */
export type ModuleKey = "vouchers" | "cards" | "loyalty"

export const MODULE_KEYS: ModuleKey[] = ["vouchers", "cards", "loyalty"]

/**
 * Dashboard features left over from the voucher-only system that the platform can hide (decision 2026-12-19).
 * Hidden means no menu entry or tab; the feature and its data stay, one switch in System settings brings it back.
 */
export type HiddenFeatureKey = "online_shop" | "pos" | "cash_up" | "web_till" | "api" | "nfc_cards"

export const HIDDEN_FEATURE_KEYS: HiddenFeatureKey[] = ["online_shop", "pos", "cash_up", "web_till", "api", "nfc_cards"]

export interface RestaurantSettings {
  /** null: vouchers do not expire (the default). */
  validity_months: number | null
  min_voucher_value: number
  max_voucher_balance: number
  max_debit_per_transaction: number
  max_debit_per_voucher_per_day: number
  max_redemptions_per_voucher_per_hour: number
  allow_reload: boolean
  allow_partial_redemption: boolean
  send_customer_emails: boolean
  public_balance: boolean
  brand_color: string
  receipt_footer: string | null
  voucher_design: VoucherDesignSettings
  /** Versioned API path of the logo (fetch it with the session: it needs the device header), null without a logo. */
  logo_url: string | null
  /** The restaurant's own switches; what is usable also needs the platform (see `SessionUser.modules`). */
  modules: Record<ModuleKey, boolean>
  /** Money and all loyalty programs on one Wallet card (trial switch, decision 2026-12-18). */
  one_card?: boolean
  platform_limits: {
    max_voucher_balance: number
    max_debit_per_transaction: number
    max_debit_per_voucher_per_day: number
    min_validity_months: number
  }
}

export interface SessionRestaurant {
  id: string
  name: string
  slug: string
  currency: string
  timezone: string
  locale: string
  status: "active" | "suspended"
  /** The platform's own test restaurant (decision 2026-10-05). */
  is_test: boolean
  settings: RestaurantSettings
}

export interface SessionUser {
  id: string
  name: string
  email: string
  locale: string
  role: { slug: RoleSlug; name: string }
  is_platform_admin: boolean
  permissions: Permission[]
  restaurant: SessionRestaurant | null
  /** Modules this user can use now (on for the platform and, with a restaurant, for the restaurant). */
  modules: ModuleKey[]
  platform: { support_email: string | null; notice: string | null; modules: ModuleKey[]; hidden_features?: HiddenFeatureKey[] }
}

export interface Customer {
  id: string
  first_name: string | null
  last_name: string | null
  full_name: string
  email: string | null
  phone: string | null
  notes: string | null
  marketing_consent: boolean
  anonymized: boolean
  vouchers_count?: number
  vouchers_balance?: number
  /** Has the restaurant's Wallet card (in the customer list): a voucher can go straight onto it. */
  has_wallet_card?: boolean
  /** The guest's cards in active programs (in the customer list, for those who may see loyalty). */
  loyalty_cards?: { id: string; program: string; type: LoyaltyProgramType; balance: number; stamps_required: number | null; last_visit_at: string | null }[]
  created_at: string
}

export interface Payment {
  id: string
  method: PaymentMethod
  method_label: string
  /** in: received for a sale or reload; out: paid back with a refund. */
  direction: "in" | "out"
  amount: number
  currency: string
  reference: string | null
  reason: string | null
  created_at: string
}

export interface Medium {
  id: string
  type: "printable_qr" | "nfc_card" | "wallet"
  role: "spend"
  status: "active" | "revoked"
  /** The inventory number of a physical card (`nfc_card`). */
  card_number: string | null
  /** One card for everything: the guest's loyalty card that carries the voucher (`wallet`). */
  loyalty_card_id?: string | null
  created_at: string
  revoked_at: string | null
}

export type CardState =
  | "manufactured"
  | "personalized"
  | "qa_passed"
  | "qa_failed"
  | "in_inventory"
  | "assigned"
  | "shipped"
  | "delivered"
  | "available"
  | "bound"
  | "active"
  | "suspended"
  | "replaced"
  | "revoked"
  | "lost"
  | "destroyed"

export interface Card {
  card_number: string
  state: CardState
  state_changed_at: string
  batch_code: string | null
  voucher: { id: string; voucher_number: string; status: VoucherStatus; is_expired?: boolean; balance: number; currency: string } | null
  successor: string | null
  /** Suspended cards: false when its keys are compromised (replace it, never resume). */
  resumable?: boolean | null
  history?: { from_state: CardState | null; to_state: CardState; reason: string; at: string | null }[]
}

export type CardBatchStatus = "in_production" | "accepted" | "rejected" | "shipped" | "on_hold" | "in_service" | "depleted" | "compromised" | "lost" | "closed"

export interface CardBatchCounts {
  in_production: number
  qa_failed: number
  central_stock: number
  in_transit: number
  available: number
  activated: number
  replaced: number
  revoked: number
  lost: number
  destroyed: number
  registered: number
}

export interface CardBatch {
  id: string
  batch_code: string
  status: CardBatchStatus
  quantity_ordered: number
  counts: CardBatchCounts
  card_design_ref: string | null
  ordered_at: string | null
  shipped_at: string | null
  delivered_at: string | null
  received_at: string | null
  tracking_ref: string | null
  /** Platform view only. */
  restaurant?: { id: string; name: string }
  key_set?: string
  manufacturer?: string
  accepted_at?: string | null
  /** The platform admin who released the batch (user id). */
  released_by?: string | null
  qa_report?: Record<string, unknown> | null
}

export type CardOrderStatus = "requested" | "accepted" | "declined"

/** A restaurant's request for new cards; the platform accepts it (a batch is ordered) or declines it. */
export interface CardOrder {
  id: string
  quantity: number
  note: string | null
  status: CardOrderStatus
  requested_by: string | null
  created_at: string
  decided_at: string | null
  decline_reason: string | null
  batch_code: string | null
  /** Platform view only. */
  restaurant?: { id: string; name: string }
}

export interface SecurityAlert {
  id: string
  rule: string
  severity: "warning" | "high" | "critical"
  restaurant_id: string | null
  subject: string | null
  occurrences: number
  first_event_seq: number
  last_event_seq: number
  first_seen_at: string
  last_seen_at: string
  status: "open" | "acknowledged"
  acknowledged_at: string | null
  note: string | null
}

export interface Voucher {
  id: string
  kind: VoucherKind
  /** Internal number: staff and support only, never printed, never a credential. */
  voucher_number: string
  voucher_number_formatted: string
  status: VoucherStatus
  /** Sold as loyalty, without payment (decision 2026-10-05): only such a voucher takes further loyalty value. */
  loyalty: boolean
  /** Bought in the restaurant's online shop. */
  online: boolean
  /** An online voucher whose gift card is picked up at the restaurant: still open, and from when. */
  card_pickup?: { open: boolean; from: string | null } | null
  currency: string
  initial_value: number
  balance: number
  total_loaded: number
  total_redeemed: number
  expires_at: string | null
  is_expired: boolean
  blocked_at: string | null
  blocked_reason: string | null
  expired_at: string | null
  recipient_name: string | null
  /** The buyer's message for the recipient, printed on the voucher. */
  gift_message: string | null
  notes: string | null
  customer?: Customer | null
  issued_by?: { id: string; name: string } | null
  media?: Medium[]
  /** Detail view: gifts e-mailed to the recipient. */
  gift_deliveries?: { email: string; send_on: string | null; status: "pending" | "sent" | "cancelled" | "failed"; sent_at: string | null }[]
  payments?: Payment[]
  /** Detail view, for those who may refund: what a refund would pay back now. */
  refundable?: number
  /** Detail view: whether this person may cancel the sale now (unused, sold today; the seller only within 15 minutes). */
  can_cancel_sale?: boolean
  last_used_at: string | null
  created_at: string
  updated_at: string
}

/** What the till sees after a voucher was presented. No customer data. */
export interface PresentedVoucher {
  id: string
  kind: VoucherKind
  restaurant_name: string
  voucher_number: string
  status: VoucherStatus
  currency: string
  balance: number
  expires_at: string | null
  is_expired: boolean
  blocked_reason: string | null
  allow_partial_redemption: boolean
  max_debit_per_transaction: number
  actions: { redeem: boolean }
}

/** Single-use, 60-second proof that the voucher's medium was presented here, now. */
export interface Presentment {
  id: string
  purpose: "spend"
  method: "printable_qr" | "live_auth"
  level: string
  expires_at: string
  voucher: PresentedVoucher
}

export interface Transaction {
  id: string
  type: TransactionType
  type_label: string
  amount: number
  balance_before: number
  balance_after: number
  currency: string
  reference: string | null
  note: string | null
  reversed: boolean
  reversed_at: string | null
  reversible: boolean
  related_transaction_id: string | null
  payment?: Payment | null
  voucher?: { id: string; kind: VoucherKind; voucher_number: string; status: VoucherStatus }
  user?: { id: string; name: string } | null
  device?: { id: string; name: string } | null
  created_at: string
}

export interface HistoryEntry {
  id: string
  kind: "transaction" | "event"
  type: string
  label: string
  amount: number | null
  balance_after: number | null
  reference: string | null
  note: string | null
  payment_method: PaymentMethod | null
  reversed: boolean
  /** The server's verdict for the signed-in account: undoable now, by this person. */
  reversible: boolean
  user: string | null
  device: string | null
  created_at: string
}

export interface StaffUser {
  id: string
  name: string
  email: string
  status: "active" | "inactive"
  locale: string
  role?: { slug: RoleSlug; name: string }
  restaurant_id: string | null
  last_login_at: string | null
  locked: boolean
  created_at: string
  /** Managers only (null otherwise): the owner allowed this manager to give loyalty. */
  can_give_loyalty: boolean | null
  /** Managers and waiters: may sell and top up vouchers. Null for owners, who always may. */
  can_sell_vouchers: boolean | null
  /** Only in platform administration responses. */
  invitation?: InvitationSummary | null
}

/**
 * State of an account's invitation (platform admin). `delivery` is the outcome of the latest e-mail:
 * "logged" means the platform only writes e-mails to its log (MAIL_MAILER=log) — nobody received it.
 */
export interface InvitationSummary {
  status: "accepted" | "pending" | "expired" | "not_sent"
  expires_at: string | null
  last_sent_at: string | null
  delivery: "queued" | "sent" | "logged" | "failed" | null
  error: string | null
}

export interface RestaurantOwner {
  id: string
  name: string
  email: string
  status: "active" | "inactive"
  last_login_at: string | null
  invitation: InvitationSummary | null
}

export interface Role {
  slug: RoleSlug
  name: string
  description: string | null
  permissions: Permission[]
  assignable: boolean
}

export interface Device {
  id: string
  name: string
  type: string
  platform: string | null
  status: "active" | "revoked"
  last_seen_at: string | null
  last_ip: string | null
  last_user?: { id: string; name: string } | null
  is_current: boolean
  revoked_at: string | null
  created_at: string
}

export interface Restaurant {
  id: string
  name: string
  slug: string
  legal_name: string | null
  vat_number: string | null
  email: string | null
  phone: string | null
  website: string | null
  address_line1: string | null
  address_line2: string | null
  postal_code: string | null
  city: string | null
  country: string
  currency: string
  timezone: string
  locale: string
  status: "active" | "suspended"
  /** The platform's own test restaurant: its cards can be put back into stock (decision 2026-10-05). */
  is_test: boolean
  suspended_at: string | null
  suspension_reason: string | null
  settings?: RestaurantSettings
  users_count?: number
  vouchers_count?: number
  outstanding_balance?: number
  /** Set when the restaurant is archived (hidden, users locked out, data kept). */
  archived_at: string | null
  owner?: RestaurantOwner | null
  created_at: string
}

export interface MailStatus {
  mailer: string
  delivers: boolean
  from_address: string | null
  from_name: string | null
  /** SMTP server (no credentials); null for other mailers. */
  host: string | null
  port: number | null
  problem: string | null
}

export interface AuditLog {
  id: string
  action: string
  auditable_type: string | null
  auditable_id: string | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  metadata: Record<string, unknown> | null
  user?: { id: string; name: string } | null
  restaurant?: { id: string; name: string } | null
  ip_address: string | null
  request_id: string | null
  created_at: string
}

export interface ApiToken {
  id: string
  name: string
  abilities: string[]
  last_used_at: string | null
  expires_at: string | null
  revoked_at: string | null
  active: boolean
  owner?: { id: string; name: string }
  kind?: "device" | "integration"
  restaurant?: { id: string; name: string } | null
  created_at: string
}

export interface NotificationTemplate {
  id: string
  key: string
  channel: string
  locale: string
  subject: string
  body: string
  is_active: boolean
  is_default: boolean
  placeholders: string[]
}

/** Loyalty at a glance for the overview (GET /dashboard/loyalty). Members are guests: one guest in two programs counts once. */
export interface LoyaltyOverview {
  members: number
  new_members_this_month: number
  new_members_previous_month: number
  active_guests: number
  inactive_guests: number
  returning_guests: number
  visits_today: number
  visits_this_month: number
  visits_previous_month: number
  rewards_today: number
  rewards_this_month: number
  rewards_ready: number
  programs: {
    id: string
    name: string
    type: LoyaltyProgramType
    color: string
    members: number
    visits_this_month: number
    rewards_this_month: number
    /** Guests with enough stamps or points for the cheapest reward. */
    reward_ready: number
  }[]
  daily: { date: string; visits: number; rewards: number; joined: number }[]
  recent: {
    id: string
    type: "welcome" | "earn" | "redeem"
    amount: number
    reward_name: string | null
    created_at: string
    card_id: string
    program: { name: string; type: LoyaltyProgramType }
    guest: string | null
    staff: string | null
  }[]
}

export interface DashboardStats {
  currency: string
  vouchers_sold: number
  vouchers_sold_this_month: number
  vouchers_active: number
  vouchers_empty: number
  vouchers_blocked: number
  vouchers_expired: number
  /** Liability towards guests: every voucher balance, expired and blocked ones included. */
  outstanding_balance: number
  outstanding_vouchers: number
  today_transactions: number
  today_redeemed: number
  monthly_revenue: number
  previous_month_revenue: number
  monthly_redeemed: number
  expiring_soon: number
}

export interface DashboardCharts {
  daily: { date: string; sold: number; redeemed: number; transactions: number }[]
  monthly: { month: string; revenue: number; redeemed: number }[]
  status_distribution: { status: VoucherStatus; count: number; balance: number }[]
}

/** How a guest carries a voucher: in the Wallet, on a plastic card or as a printed or mailed QR code. */
export type VoucherMedium = "wallet" | "nfc_card" | "printable_qr"

export interface OpenBalance {
  vouchers: number
  balance: number
  media: { medium: VoucherMedium; vouchers: number; balance: number }[]
}

/** Guests by name, at most three; `count` is everybody. */
export interface GuestNames {
  count: number
  names: string[]
}

/** The overview's charts (GET /insights/overview). */
export interface OverviewInsights {
  currency: string
  /** Money kept in the period; `other` is money without a recorded payment. */
  revenue: { total: number; previous: number; by_method: Partial<Record<PaymentMethod | "other", number>> }
  days: { date: string; sales: number; redemptions: number }[]
  previous: { sales: number; redemptions: number }
  funnel: { sold: number; used: number; half: number; empty: number }
  outstanding: OpenBalance
  top_vouchers: {
    id: string
    last4: string
    balance: number
    medium: VoucherMedium
    customer: string | null
    recipient_name: string | null
    created_at: string
  }[]
  /** Never used since their sale, 60 days ago or longer. */
  unused: { vouchers: number; balance: number }
  /** The last 30 days. */
  redemptions: { count: number; amount: number }
}

export interface VoucherInsights {
  currency: string
  outstanding: OpenBalance
  buckets: { from: number; to: number | null; vouchers: number; balance: number }[]
  unused: { vouchers: number; balance: number }
  /** Vouchers per status as staff see it; a status without vouchers may be missing. */
  counts: Partial<Record<VoucherStatus | "empty", number>>
}

export interface TransactionSummary {
  currency: string
  count: number
  sold: number
  reloaded: number
  gifted: number
  redeemed: number
  refunded: number
  unit: "day" | "month"
  series: { date: string; in: number; out: number }[]
}

export interface CustomerInsights {
  top: { id: string; name: string | null; visits: number }[]
  days: { date: string; visits: number }[]
  inactive: GuestNames
}

export interface LoyaltyInsights {
  /** Cards by how full they are: below 25, 50, 80, 100 % and full. */
  fill: number[]
  ready: GuestNames
  rewards: number
  today: { visits: number; stamps: number; rewards: number }
  programs: { id: string; members: number; average: number; reward_ready: number }[]
}

export interface TeamInsights {
  currency: string
  people: { id: string; name: string; sold: number; bookings: number }[]
  /** Bookings per hour of the day, 0 to 23. */
  hours: number[]
}

export interface AuditInsights {
  total: number
  areas: Record<string, number>
}

export interface PlatformStats {
  restaurants_total: number
  restaurants_active: number
  restaurants_archived: number
  vouchers_total: number
  vouchers_active: number
  transactions_this_month: number
  volume_sold_this_month: number
}

export interface SystemSetting {
  key: string
  value: unknown
  type: string
  description: string | null
  is_public: boolean
}

export interface Paginated<T> {
  data: T[]
  links: { first: string | null; last: string | null; prev: string | null; next: string | null }
  meta: { current_page: number; from: number | null; last_page: number; per_page: number; to: number | null; total: number }
}

/** Settings › Online-Shop (owners). */
export interface OnlineShopState {
  configured: boolean
  provider: string
  account: { charges_enabled: boolean; payouts_enabled: boolean; details_submitted: boolean; enabled_at: string | null } | null
  shop: {
    enabled: boolean
    amounts: number[]
    custom_amount: boolean
    max_amount: number
    card_pickup: boolean
    headline: string | null
    intro: string | null
    terms_url: string | null
    imprint_url: string | null
  }
  limits: { min_amount: number; max_amount: number }
  url: string
  qr_svg: string
}

export type OnlineOrderStatus = "pending" | "paid" | "expired" | "refunded" | "disputed"

export interface OnlineOrder {
  id: string
  status: OnlineOrderStatus
  amount: number
  currency: string
  buyer_email: string
  buyer_name: string | null
  recipient_name: string | null
  card_pickup: boolean
  card_pickup_from: string | null
  card_picked_up_at: string | null
  paid_at: string | null
  created_at: string
  voucher: { id: string; voucher_number: string; status: VoucherStatus; balance: number } | null
}

/** The public shop of a restaurant (/g/{slug}). */
export interface PublicShop {
  restaurant: { name: string; slug: string; locale: string; website: string | null }
  currency: string
  brand_color: string | null
  logo_url: string | null
  headline: string | null
  intro: string | null
  amounts: number[]
  custom_amount: boolean
  min_amount: number
  max_amount: number
  card_pickup: boolean
  /** Gifts can go to the recipient's Wallet: the shop offers sending it to them. */
  wallet?: boolean
  terms_url: string | null
  imprint_url: string | null
  validity_months: number | null
}

/** Settings › Kassensysteme (decision 2026-10-07): a POS system connected to the restaurant and its tills. */
export interface PartnerConnection {
  id: string
  partner: { name: string }
  status: "active" | "revoked"
  connected_at: string
  terminals: { id: string; name: string; status: "active" | "revoked"; last_seen_at: string | null }[]
}

/** A connection code not used yet (the code itself is never shown again). */
export interface PartnerOpenCode {
  id: string
  created_at: string
  created_by: string | null
  expires_at: string
}

/** Admin › Kassen-Partner: a POS company with a partner key. */
export interface AdminPartner {
  id: string
  name: string
  contact_email: string | null
  status: "active" | "suspended"
  key_prefix: string
  last_used_at: string | null
  created_at: string
  restaurants: { id: string; name: string | null; connected_at: string }[]
}

export interface PlatformModules {
  modules: { key: ModuleKey; setting: string; enabled: boolean }[]
  /** Open voucher balance per currency (minor units): money guests still hold if vouchers are switched off. */
  outstanding_voucher_balance: Record<string, number>
}

export interface RestaurantModules {
  modules: Record<ModuleKey, boolean>
  enabled: ModuleKey[]
  outstanding_voucher_balance: Record<string, number>
}

// ---------------------------------------------------------------- loyalty (decision 2026-12-16)

export type LoyaltyProgramType = "stamps" | "points"

export interface LoyaltyReward {
  id: string
  name: string
  description: string | null
  /** Stamps or points the reward takes off the card. */
  cost: number
  active: boolean
  /** False for the program's first reward, which always stays (only on a program's rewards list). */
  removable?: boolean
}

export interface LoyaltyProgram {
  id: string
  type: LoyaltyProgramType
  name: string
  description: string | null
  stamps_required: number | null
  /** Points per 1.00 of the restaurant's currency. */
  points_per_unit: number | null
  welcome_bonus: number
  color: string
  /** Wallet pass text colour; null = white or black, whichever reads on the card colour. */
  text_color: string | null
  /** Wallet stamps; null = the text colour. */
  stamp_color: string | null
  /** The restaurant's name next to the logo on the pass. */
  show_name: boolean
  /** Logo height in Apple Wallet's logo box, percent (40–100); below 100 it keeps a margin from the edges. */
  logo_scale: number
  /** Which part of a tall strip picture shows: 0 top … 100 bottom. */
  strip_position: number
  /** The program's own pictures (API paths with version), null = none. */
  logo_url: string | null
  strip_url: string | null
  stamp_url: string | null
  /** Lock screen and notification icon; without it the logo is used. */
  icon_url: string | null
  /** The restaurant's logo, used on the pass when the program has none of its own. */
  restaurant_logo_url: string | null
  /** The back of the pass. */
  info_reservation_url: string | null
  info_phone: string | null
  info_email: string | null
  info_website: string | null
  info_address: string | null
  info_hours: string | null
  info_privacy_url: string | null
  info_menu_url: string | null
  info_review_url: string | null
  info_instagram_url: string | null
  info_facebook_url: string | null
  info_tiktok_url: string | null
  join_code: string
  join_url: string
  join_qr_svg: string
  join_enabled: boolean
  ask_phone: boolean
  ask_birthday: boolean
  terms: string | null
  /** Automatic greeting on the pass on the guest's birthday; "{name}" is the guest's first name. */
  birthday_message: string | null
  winback_message: string | null
  winback_days: number
  /** The restaurant on the Wallet pass: the iPhone offers the card on the lock screen nearby. */
  location_lat: number | null
  location_lng: number | null
  location_text: string | null
  status: "active" | "archived"
  rewards: LoyaltyReward[]
  cards_count?: number
  created_at: string
}

export interface LoyaltyCard {
  id: string
  number: string
  status: "active" | "blocked"
  balance: number
  lifetime_earned: number
  rewards_redeemed: number
  visits: number
  last_visit_at: string | null
  birthday: string | null
  created_at: string
  program: Pick<LoyaltyProgram, "id" | "type" | "name" | "stamps_required" | "points_per_unit" | "color" | "status"> | null
  customer?: { id: string; full_name: string; email: string | null; phone: string | null }
  available_rewards: (LoyaltyReward & { affordable: boolean })[] | null
  /** One card for everything, in the member list: the guest's programs, money (null without vouchers) and visits in total. */
  one_card?: {
    programs: { card_id: string; name: string; type: LoyaltyProgramType; color: string; stamps_required: number | null; balance: number }[]
    money: number | null
    visits: number
    last_visit_at: string | null
  } | null
}

/** One card for everything, as staff see it after a scan: every program of the guest and the money on the card. */
export interface OneCardView {
  cards: LoyaltyCard[]
  /** Null when the restaurant has no vouchers module. */
  money: {
    balance: number
    currency: string
    vouchers: { id: string; voucher_number: string; balance: number; is_loyalty: boolean; expires_at: string | null }[]
  } | null
}

export type LoyaltyMessageAudience = "all" | "inactive" | "reward_ready"

export interface LoyaltyMessage {
  id: string
  kind: "manual" | "birthday" | "winback"
  audience: LoyaltyMessageAudience | "birthday"
  body: string
  recipients: number
  wallet_devices: number
  created_at: string
}

export interface LoyaltyMessages {
  data: LoyaltyMessage[]
  reach: Record<LoyaltyMessageAudience, { members: number; wallet: number }>
  daily_limit: number
}

export type LoyaltyEventType = "welcome" | "earn" | "redeem" | "adjust"

export interface LoyaltyEvent {
  id: string
  type: LoyaltyEventType
  amount: number
  balance_before: number
  balance_after: number
  reward_id: string | null
  reward_name: string | null
  /** Points programs: the bill (minor units). */
  spend: number | null
  note: string | null
  user?: { id: string; name: string } | null
  created_at: string
}

export type LoyaltyLinkKind = "menu" | "review" | "instagram" | "facebook" | "tiktok"

/** The public join page /l/[code]. */
export interface PublicLoyaltyProgram {
  restaurant: { name: string; locale: string; website: string | null; logo_url: string | null }
  currency: string
  type: LoyaltyProgramType
  name: string
  description: string | null
  stamps_required: number | null
  points_per_unit: number | null
  welcome_bonus: number
  color: string
  ask_phone: boolean
  ask_birthday: boolean
  terms: string | null
  /** Menu, Google review and social media links, in display order. */
  links: { kind: LoyaltyLinkKind; url: string }[]
  join_open: boolean
  rewards: { name: string; description: string | null; cost: number }[]
}

/** The guest's own card page /l/card. */
export interface PublicLoyaltyCard {
  program: PublicLoyaltyProgram
  card: {
    number: string
    status: "active" | "blocked"
    balance: number
    visits: number
    /** The day (YYYY-MM-DD) each stamp now on the card was given, oldest first; empty for points. */
    stamp_dates?: string[]
    qr: string
    qr_svg: string
    first_name: string | null
    /** The restaurant's latest message to this guest (also on the Wallet pass). */
    message: string | null
    message_at: string | null
  }
  /** Which Wallet passes the server can issue (none until its Apple certificate is set). */
  wallet: { apple: boolean; google: boolean }
  /** One card for everything: the guest's other programs and the money on the card; null when off. */
  one_card?: {
    programs: {
      name: string
      type: LoyaltyProgramType
      color: string
      stamps_required: number | null
      balance: number
      status: "active" | "blocked"
      rewards: { name: string; cost: number }[]
    }[]
    money: { balance: number; currency: string } | null
  } | null
}

/** A gift link's page (/gift#…): the gift, and the program to join to add it to Wallet (null when it cannot). */
export interface PublicGift {
  state: "open" | "added"
  restaurant: { name: string; locale: string; website: string | null }
  gift: { balance: number; currency: string; expires_at: string | null; recipient_name: string | null; gift_message: string | null } | null
  program: PublicLoyaltyProgram | null
}
