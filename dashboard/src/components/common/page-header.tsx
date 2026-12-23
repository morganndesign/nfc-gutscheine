"use client"

import type { ReactNode } from "react"
import Link from "next/link"
import { ArrowLeft } from "lucide-react"
import { useDocumentTitle } from "@/hooks/use-document-title"

/** The way back to the list a page belongs to. */
export function BackLink({ href, children }: { href: string; children: ReactNode }) {
  return (
    <Link
      href={href}
      className="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 inline-flex min-h-10 items-center gap-2 rounded-md text-sm font-medium outline-none focus-visible:ring-3"
    >
      <ArrowLeft className="size-5" aria-hidden /> {children}
    </Link>
  )
}

export function PageHeader({ title, description, actions, back }: { title: ReactNode; description?: ReactNode; actions?: ReactNode; back?: ReactNode }) {
  useDocumentTitle(typeof title === "string" ? title : null)
  return (
    <div>
      {back}
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="max-w-170 min-w-0">
          <h1 className="text-[40px] leading-12 font-semibold tracking-[-0.025em] [overflow-wrap:anywhere]">{title}</h1>
          {description ? <p className="text-muted-foreground mt-2 text-sm">{description}</p> : null}
        </div>
        {actions ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
      </div>
    </div>
  )
}
