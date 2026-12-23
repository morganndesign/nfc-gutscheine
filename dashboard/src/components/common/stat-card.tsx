import type { LucideIcon } from "lucide-react"
import type { ReactNode } from "react"
import { Skeleton } from "@/components/ui/skeleton"
import { cn } from "@/lib/utils"

export function StatCard({
  label,
  value,
  hint,
  icon: Icon,
  loading,
  className,
}: {
  label: string
  value: ReactNode
  hint?: ReactNode
  icon?: LucideIcon
  loading?: boolean
  className?: string
}) {
  return (
    <div className={cn("gx-card", className)}>
      <div className="text-muted-foreground flex items-center justify-between gap-2 text-xs">
        <span>{label}</span>
        {Icon ? <Icon className="size-5" aria-hidden /> : null}
      </div>
      <div className="tabular mt-2 truncate text-2xl leading-8 font-semibold tracking-[-0.025em]">{loading ? <Skeleton className="h-8 w-28" /> : value}</div>
      {hint ? <div className="text-muted-foreground mt-1 text-xs">{loading ? <Skeleton className="h-3 w-20" /> : hint}</div> : null}
    </div>
  )
}
