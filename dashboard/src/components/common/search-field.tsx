"use client"

import { Search } from "lucide-react"
import { Input } from "@/components/ui/input"
import { cn } from "@/lib/utils"

/** The search box above a list. */
export function SearchField({
  value,
  onChange,
  placeholder,
  label,
  className,
}: {
  value: string
  onChange: (value: string) => void
  placeholder: string
  label: string
  className?: string
}) {
  return (
    <div className={cn("relative min-w-0 flex-[1_1_256px]", className)}>
      <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-4 size-6 -translate-y-1/2" aria-hidden />
      <Input value={value} onChange={(e) => onChange(e.target.value)} placeholder={placeholder} aria-label={label} className="pl-12" />
    </div>
  )
}
