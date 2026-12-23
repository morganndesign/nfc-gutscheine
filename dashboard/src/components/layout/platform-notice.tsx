"use client"

import { Info } from "lucide-react"
import { useAuth } from "@/lib/auth"

/** Platform-wide announcement (System settings → maintenance notice). */
export function PlatformNotice() {
  const { user } = useAuth()
  const notice = user?.platform?.notice?.trim()
  if (!notice) return null

  return (
    <div role="status" className="bg-primary text-primary-foreground flex items-center justify-center gap-2 px-4 py-2 text-xs">
      <Info className="size-5 shrink-0" aria-hidden />
      <span>{notice}</span>
    </div>
  )
}
