import {
  ArrowLeftRight,
  Building2,
  CreditCard,
  Package,
  ShieldAlert,
  QrCode,
  Ticket,
  LayoutDashboard,
  ScrollText,
  Settings,
  ShieldCheck,
  ScanLine,
  Smartphone,
  Star,
  Plug,
  SlidersHorizontal,
  Users,
  UserSquare2,
  Wallet,
  type LucideIcon,
} from "lucide-react"
import type { HiddenFeatureKey, ModuleKey, Permission } from "@/lib/api/types"
import type { MessageKey } from "@/lib/i18n/catalog"

export interface NavItem {
  href: string
  label: MessageKey
  icon: LucideIcon
  permission: Permission
  /** Not shown to people with this permission: they reach the page another way. */
  unlessPermission?: Permission
  requiresRestaurant?: boolean
  /** Hidden when this product module is switched off (for the platform or the restaurant). */
  module?: ModuleKey
  /** Hidden when the platform hid this leftover feature (Admin → System settings). */
  feature?: HiddenFeatureKey
  /** Number shown next to the entry, e.g. open card orders waiting for the platform. */
  badge?: "openCardOrders"
}

export const RESTAURANT_NAV: NavItem[] = [
  { href: "/dashboard", label: "nav.dashboard", icon: LayoutDashboard, permission: "dashboard.view", requiresRestaurant: true },
  { href: "/vouchers", module: "vouchers", label: "nav.vouchers", icon: Ticket, permission: "vouchers.view", requiresRestaurant: true },
  // Whoever may sell but not see all vouchers (a waiter the owner allowed): straight to the sale form.
  {
    href: "/vouchers/new",
    module: "vouchers",
    label: "vouchers.sell",
    icon: Ticket,
    permission: "vouchers.sell",
    unlessPermission: "vouchers.view",
    requiresRestaurant: true,
  },
  { href: "/transactions", module: "vouchers", label: "nav.transactions", icon: ArrowLeftRight, permission: "transactions.view", requiresRestaurant: true },
  { href: "/cash-up", module: "vouchers", feature: "cash_up", label: "nav.cashUp", icon: Wallet, permission: "transactions.view", requiresRestaurant: true },
  { href: "/customers", label: "nav.customers", icon: UserSquare2, permission: "customers.view", requiresRestaurant: true },
  { href: "/loyalty", module: "loyalty", label: "nav.loyalty", icon: Star, permission: "loyalty.view", requiresRestaurant: true },
  { href: "/loyalty/scan", module: "loyalty", label: "nav.loyaltyScan", icon: ScanLine, permission: "loyalty.stamp", requiresRestaurant: true },
  { href: "/cards", module: "cards", feature: "nfc_cards", label: "nav.cards", icon: CreditCard, permission: "cards.view", requiresRestaurant: true },
  { href: "/waiter", module: "vouchers", feature: "web_till", label: "nav.redeem", icon: QrCode, permission: "vouchers.redeem", requiresRestaurant: true },
]

export const MANAGE_NAV: NavItem[] = [
  { href: "/team", label: "nav.team", icon: Users, permission: "users.view", requiresRestaurant: true },
  { href: "/devices", label: "nav.devices", icon: Smartphone, permission: "devices.view", requiresRestaurant: true },
  { href: "/audit", label: "nav.audit", icon: ScrollText, permission: "audit.view", requiresRestaurant: true },
  { href: "/settings", label: "nav.settings", icon: Settings, permission: "settings.manage", requiresRestaurant: true },
]

export const PLATFORM_NAV: NavItem[] = [
  { href: "/admin", label: "nav.restaurants", icon: Building2, permission: "platform.restaurants.manage" },
  {
    href: "/admin/card-batches",
    module: "cards",
    feature: "nfc_cards",
    label: "nav.cardBatches",
    icon: Package,
    permission: "platform.cards.manage",
    badge: "openCardOrders",
  },
  { href: "/admin/security", label: "nav.securityAlerts", icon: ShieldAlert, permission: "platform.audit.view" },
  { href: "/admin/audit", label: "nav.platformAudit", icon: ShieldCheck, permission: "platform.audit.view" },
  { href: "/admin/partners", feature: "pos", label: "nav.partners", icon: Plug, permission: "platform.settings.manage" },
  { href: "/admin/settings", label: "nav.systemSettings", icon: SlidersHorizontal, permission: "platform.settings.manage" },
]

interface NavUser {
  permissions: Permission[]
  restaurant: unknown
  modules: ModuleKey[]
  platform?: { hidden_features?: HiddenFeatureKey[] }
}

/** Whether the platform hid a leftover feature (decision 2026-12-19). */
export function featureHidden(user: { platform?: { hidden_features?: HiddenFeatureKey[] } } | null | undefined, feature: HiddenFeatureKey): boolean {
  return !!user?.platform?.hidden_features?.includes(feature)
}

/** Whether `user` may see a navigation entry: permission, restaurant, module and hidden features. */
export function navItemVisible(item: NavItem, user: NavUser): boolean {
  return (
    user.permissions.includes(item.permission) &&
    (!item.unlessPermission || !user.permissions.includes(item.unlessPermission)) &&
    (!item.requiresRestaurant || !!user.restaurant) &&
    (!item.module || user.modules.includes(item.module)) &&
    (!item.feature || !featureHidden(user, item.feature))
  )
}

/** The navigation entry a page belongs to: the longest matching prefix, if any (for `user`, without entries meant for others). */
export function navItemForPath(pathname: string, user?: NavUser): NavItem | undefined {
  return [...RESTAURANT_NAV, ...MANAGE_NAV, ...PLATFORM_NAV]
    .filter((i) => pathname === i.href || pathname.startsWith(`${i.href}/`))
    .filter((i) => !user || !i.unlessPermission || !user.permissions.includes(i.unlessPermission))
    .sort((a, b) => b.href.length - a.href.length)[0]
}

/** The module a page belongs to, if any. */
export function moduleForPath(pathname: string): ModuleKey | undefined {
  return navItemForPath(pathname)?.module
}
