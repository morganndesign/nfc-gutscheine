"use client"

import type { ReactNode } from "react"
import { TooltipLayer } from "@/components/design/tooltip-layer"
import { AuthGuard } from "@/components/layout/auth-guard"
import { PlatformNotice } from "@/components/layout/platform-notice"
import { TopBar } from "@/components/layout/top-bar"

export default function AppLayout({ children }: { children: ReactNode }) {
  return (
    <AuthGuard>
      <div data-staff-app className="min-h-dvh">
        <PlatformNotice />
        <TopBar />
        <main className="mx-auto w-full max-w-360 px-4 pt-4 pb-10 min-[901px]:px-8">
          <div className="gx-view">{children}</div>
        </main>
        <TooltipLayer />
      </div>
    </AuthGuard>
  )
}
