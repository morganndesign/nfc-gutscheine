"use client"

import { useEffect, useRef, type ReactNode } from "react"
import Link from "next/link"
import { usePathname, useRouter } from "next/navigation"
import { useTheme } from "next-themes"
import { Check, Gift, Languages, LogOut, Monitor, Moon, ScanLine, Settings, Sun, UserCog } from "lucide-react"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuSeparator,
  DropdownMenuSub,
  DropdownMenuSubContent,
  DropdownMenuSubTrigger,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { BrandMark } from "@/components/layout/brand-mark"
import { MANAGE_NAV, PLATFORM_NAV, RESTAURANT_NAV, navItemForPath, navItemVisible, type NavItem } from "@/components/layout/nav"
import { useAdminCardOrders } from "@/lib/api/hooks"
import { useAuth } from "@/lib/auth"
import { LANGUAGES, useI18n } from "@/lib/i18n"
import type { MessageKey } from "@/lib/i18n/catalog"
import { cn } from "@/lib/utils"

function CountBadge({ count, label, className }: { count: number; label: string; className?: string }) {
  return (
    <span
      className={cn(
        "bg-pri tabular inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1 text-xs font-medium text-white dark:text-[#0e0f11]",
        className,
      )}
      aria-label={label}
    >
      {count}
    </span>
  )
}

/** The main areas as a pill; the ink marker slides to the page that is open. */
function PillNav({ items, isActive, badge }: { items: NavItem[]; isActive: (href: string) => boolean; badge: (item: NavItem) => ReactNode }) {
  const { t, language } = useI18n()
  const nav = useRef<HTMLElement>(null)
  const marker = useRef<HTMLSpanElement>(null)
  const active = items.find((i) => isActive(i.href))?.href
  const shown = items.map((i) => i.href).join()

  useEffect(() => {
    const list = nav.current
    if (!list) return
    const place = () => {
      const mark = marker.current
      if (!mark) return
      const link = list.querySelector<HTMLElement>("[aria-current]")
      mark.style.width = `${link?.offsetWidth ?? 0}px`
      if (link) mark.style.transform = `translateX(${link.offsetLeft}px)`
    }
    place()
    const link = list.querySelector<HTMLElement>("[aria-current]")
    // Only the strip itself scrolls, never the page.
    if (link) list.scrollLeft = link.offsetLeft - (list.clientWidth - link.offsetWidth) / 2
    const observer = new ResizeObserver(place)
    observer.observe(list)
    for (const child of list.children) if (child !== marker.current) observer.observe(child)
    return () => observer.disconnect()
  }, [active, shown, language])

  return (
    <nav
      ref={nav}
      aria-label={t("nav.main")}
      className="relative flex [scrollbar-width:none] gap-0.5 max-[1180px]:order-3 max-[1180px]:-mx-4 max-[1180px]:flex-[1_0_100vw] max-[1180px]:overflow-x-auto max-[1180px]:px-4 min-[1181px]:mx-auto"
    >
      <span
        ref={marker}
        aria-hidden="true"
        className="bg-primary ease-soft absolute inset-y-0 left-0 w-0 rounded-lg shadow-[0_6px_14px_#0000002e,inset_0_1px_#ffffff40] transition-[transform,width] duration-450 motion-reduce:transition-none"
      />
      {items.map((item) => (
        <Link
          key={item.href}
          href={item.href}
          aria-current={item.href === active ? "page" : undefined}
          className="aria-[current]:text-primary-foreground not-aria-[current]:hover:text-pri focus-visible:ring-ring/50 relative z-1 flex flex-none items-center gap-2 rounded-lg px-4 py-2 text-xs font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-3 focus-visible:ring-inset max-[1180px]:min-h-10"
        >
          {t(item.label)}
          {badge(item)}
        </Link>
      ))}
    </nav>
  )
}

/** Links in the menu behind the gear. */
function MenuLinks({ items, isActive, badge }: { items: NavItem[]; isActive: (href: string) => boolean; badge: (item: NavItem) => ReactNode }) {
  const { t } = useI18n()
  return (
    <DropdownMenuGroup>
      {items.map((item) => (
        <DropdownMenuItem key={item.href} asChild>
          <Link href={item.href} aria-current={isActive(item.href) ? "page" : undefined} className="aria-[current]:bg-accent">
            <item.icon />
            <span className="flex-1">{t(item.label)}</span>
            {badge(item)}
          </Link>
        </DropdownMenuItem>
      ))}
    </DropdownMenuGroup>
  )
}

export function TopBar() {
  const { user, can, logout } = useAuth()
  const pathname = usePathname()
  const router = useRouter()
  const { theme, resolvedTheme, setTheme } = useTheme()
  const { t, language, setLanguage } = useI18n()
  // Restaurants waiting for an answer to a card order (refreshed every minute).
  const cardOrders = useAdminCardOrders(!!user && can("platform.cards.manage") && user.modules.includes("cards"))
  const openCardOrders = (cardOrders.data ?? []).filter((o) => o.status === "requested").length

  if (!user) return null
  const visible = (items: NavItem[]) => items.filter((i) => navItemVisible(i, user))
  const current = navItemForPath(pathname, user)?.href
  const isActive = (href: string) => (href === "/admin" ? pathname === "/admin" || pathname.startsWith("/admin/restaurants") : current === href)

  const areas = visible(RESTAURANT_NAV)
  const canStamp = areas.some((i) => i.href === "/loyalty/scan")
  const canSell = user.modules.includes("vouchers") && !!user.restaurant && can("vouchers.sell")
  // Selling and stamping are the round buttons on the right. Whoever has little else to open also gets them by name.
  const pills = can("dashboard.view") ? areas.filter((i) => i.href !== "/loyalty/scan") : areas
  const manage = visible(MANAGE_NAV)
  const platform = visible(PLATFORM_NAV)
  const platformFirst = pills.length === 0

  const ordersLabel = t("admin.orders.notice", { count: String(openCardOrders) })
  const badge = (item: NavItem) => (item.badge === "openCardOrders" && openCardOrders > 0 ? <CountBadge count={openCardOrders} label={ordersLabel} /> : null)
  const ordersWaiting = openCardOrders > 0 && !platformFirst && platform.some((i) => i.badge === "openCardOrders")
  const dark = resolvedTheme === "dark"
  const round = "rounded-full"

  return (
    <header className="no-print mx-auto flex w-full max-w-360 flex-wrap items-center gap-x-2 gap-y-4 px-4 py-4 min-[560px]:gap-x-6 min-[901px]:px-8">
      <Link
        href="/"
        className="focus-visible:ring-ring/50 flex items-center gap-2 rounded-lg text-sm font-semibold tracking-[-0.02em] outline-none focus-visible:ring-3"
      >
        <BrandMark className="size-8" />
        <span className="max-[560px]:sr-only">GiftCard Pro</span>
      </Link>
      <PillNav items={platformFirst ? platform : pills} isActive={isActive} badge={badge} />
      <div className="flex gap-2 max-[1180px]:ml-auto">
        <Button
          variant="outline"
          size="icon"
          className={round}
          aria-label={t("menu.switchAppearance")}
          title={t("menu.switchAppearance")}
          onClick={() => setTheme(dark ? "light" : "dark")}
        >
          <Moon className="dark:hidden" />
          <Sun className="hidden dark:block" />
        </Button>
        {canSell ? (
          <Button asChild variant="outline" size="icon" className={round}>
            <Link href="/vouchers/new" aria-label={t("vouchers.sell")} title={t("vouchers.sell")}>
              <Gift />
            </Link>
          </Button>
        ) : null}
        {canStamp ? (
          <Button asChild size="icon" className={round}>
            <Link href="/loyalty/scan" aria-label={t("nav.loyaltyScan")} title={t("nav.loyaltyScan")}>
              <ScanLine />
            </Link>
          </Button>
        ) : null}
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button variant="outline" size="icon" className={cn(round, "group relative")} aria-label={t("nav.menu")} title={t("nav.menu")}>
              <Settings className="ease-soft transition-transform duration-350 group-hover:rotate-90 group-aria-expanded:rotate-90 motion-reduce:transition-none" />
              {ordersWaiting ? <CountBadge count={openCardOrders} label={ordersLabel} className="absolute -top-1 -right-1" /> : null}
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent className="w-72" align="end" sideOffset={8}>
            <DropdownMenuLabel className="font-normal">
              <div className="text-foreground truncate text-sm font-semibold">{user.restaurant?.name ?? user.name}</div>
              {user.restaurant ? <div className="truncate">{user.name}</div> : null}
              <div className="truncate">{t(`roles.${user.role.slug}` as MessageKey)}</div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            {manage.length ? (
              <>
                <MenuLinks items={manage} isActive={isActive} badge={badge} />
                <DropdownMenuSeparator />
              </>
            ) : null}
            {platform.length && !platformFirst ? (
              <>
                <DropdownMenuLabel>{t("nav.groupPlatform")}</DropdownMenuLabel>
                <MenuLinks items={platform} isActive={isActive} badge={badge} />
                <DropdownMenuSeparator />
              </>
            ) : null}
            <DropdownMenuItem onSelect={() => router.push("/account")}>
              <UserCog /> {t("menu.account")}
            </DropdownMenuItem>
            <DropdownMenuSub>
              <DropdownMenuSubTrigger>
                <Sun /> {t("menu.appearance")}
              </DropdownMenuSubTrigger>
              <DropdownMenuSubContent>
                <DropdownMenuRadioGroup value={theme} onValueChange={setTheme}>
                  <DropdownMenuRadioItem value="light">
                    <Sun /> {t("menu.light")}
                  </DropdownMenuRadioItem>
                  <DropdownMenuRadioItem value="dark">
                    <Moon /> {t("menu.dark")}
                  </DropdownMenuRadioItem>
                  <DropdownMenuRadioItem value="system">
                    <Monitor /> {t("menu.system")}
                  </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
              </DropdownMenuSubContent>
            </DropdownMenuSub>
            <DropdownMenuSub>
              <DropdownMenuSubTrigger>
                <Languages /> {t("common.language")}
              </DropdownMenuSubTrigger>
              <DropdownMenuSubContent>
                {LANGUAGES.map((l) => (
                  <DropdownMenuItem key={l.code} onSelect={() => void setLanguage(l.code)}>
                    <Check className={l.code === language ? "" : "invisible"} /> {l.label}
                  </DropdownMenuItem>
                ))}
              </DropdownMenuSubContent>
            </DropdownMenuSub>
            <DropdownMenuSeparator />
            <DropdownMenuItem
              onSelect={async () => {
                await logout()
                router.replace("/login")
              }}
            >
              <LogOut /> {t("menu.signOut")}
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </header>
  )
}
