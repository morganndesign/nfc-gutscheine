import { Skeleton } from "@/components/ui/skeleton"

/** Placeholder rows while a list loads. */
export function ListLoading({ rows = 8 }: { rows?: number }) {
  return (
    <div className="mt-4 space-y-3" aria-hidden="true">
      {Array.from({ length: rows }).map((_, i) => (
        <Skeleton key={i} className="h-12 w-full" />
      ))}
    </div>
  )
}
