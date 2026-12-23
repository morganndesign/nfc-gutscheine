import { formatBucket } from "@/lib/chart-dates"
import { isoToDateInput, todayInput } from "@/lib/format"
import type { Translate } from "@/lib/i18n"

/** The heading of a day in a list: "Today", "Yesterday" or "Sunday, 20 December" (YYYY-MM-DD in the restaurant's time zone). */
export function dayTitle(t: Translate, day: string): string {
  const today = todayInput()
  if (day === today) return t("insights.bookings.todayTitle")
  if (day === todayInput(-1)) return t("insights.bookings.yesterday")
  return formatBucket(day, { weekday: "long", day: "numeric", month: "long", ...(day.slice(0, 4) === today.slice(0, 4) ? {} : { year: "numeric" }) })
}

/** Rows newest first, split where the day changes. */
export function byDay<T extends { created_at: string }>(rows: T[]): { day: string; rows: T[] }[] {
  const days: { day: string; rows: T[] }[] = []
  for (const row of rows) {
    const day = isoToDateInput(row.created_at)
    if (days.at(-1)?.day !== day) days.push({ day, rows: [] })
    days.at(-1)!.rows.push(row)
  }
  return days
}
