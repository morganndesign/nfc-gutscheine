"use client"

import type { ReactNode } from "react"
import { LANGUAGES, useI18n } from "@/lib/i18n"
import type { PublicLoyaltyProgram } from "@/lib/api/types"
import { cn } from "@/lib/utils"

const SHORT = { de: "DE", en: "EN", bs: "BHS" } as const

/** The frame of a restaurant's public loyalty pages: its logo (or its name when there is none), the language choice. */
export function LoyaltyFrame({ program, children }: { program: PublicLoyaltyProgram | null; children: ReactNode }) {
  const { language, setLanguage, t } = useI18n()
  const color = program?.color ?? "#1F2937"

  return (
    <div className="bg-muted/40 min-h-dvh">
      <div className="mx-auto flex min-h-dvh max-w-md flex-col px-4 py-6 sm:py-10">
        <header className="mb-6 flex items-center justify-between gap-3">
          <div className="flex min-w-0 items-center gap-3">
            {program?.restaurant.logo_url ? (
              // On the card colour, like on the Wallet pass: a white logo stays visible on this light page (2026-12-21).
              <span className="rounded-xl px-3 py-2" style={{ background: color }}>
                {/* eslint-disable-next-line @next/next/no-img-element -- the restaurant's own logo, instead of its name */}
                <img src={program.restaurant.logo_url} alt={program.restaurant.name} className="block h-10 max-w-[180px] object-contain object-left" />
              </span>
            ) : (
              <>
                <span aria-hidden className="size-3 rounded-full" style={{ background: color }} />
                <span className="truncate text-lg font-semibold">{program?.restaurant.name}</span>
              </>
            )}
          </div>
          <div role="group" aria-label={t("common.language")} className="flex gap-1">
            {LANGUAGES.map((l) => (
              <button
                key={l.code}
                type="button"
                lang={l.code}
                aria-pressed={language === l.code}
                onClick={() => void setLanguage(l.code)}
                className={cn("rounded-md px-2 py-1 text-xs", language === l.code ? "bg-background font-medium shadow-sm" : "text-muted-foreground")}
              >
                {SHORT[l.code]}
              </button>
            ))}
          </div>
        </header>
        <main className="flex-1">{children}</main>
        <footer className="text-muted-foreground mt-8 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs">
          {program?.restaurant.website ? (
            <a href={program.restaurant.website} target="_blank" rel="noopener" className="hover:underline">
              {program.restaurant.website.replace(/^https?:\/\//, "")}
            </a>
          ) : null}
          <span>{t("loyalty.poweredBy")}</span>
        </footer>
      </div>
    </div>
  )
}
