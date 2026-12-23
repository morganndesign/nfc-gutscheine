import { intlTag } from "./i18n/format.ts"
import { currentLanguage } from "./i18n/state.ts"

/**
 * Chart buckets are calendar days of the restaurant ("2026-12-22", "2026-12"). They are written as plain UTC dates so
 * that no timezone can shift them.
 */
export function bucketDate(bucket: string): Date {
  return new Date(`${bucket.length === 7 ? `${bucket}-01` : bucket}T00:00:00Z`)
}

export function formatBucket(bucket: string, options: Intl.DateTimeFormatOptions): string {
  return new Intl.DateTimeFormat(intlTag(currentLanguage()), { ...options, timeZone: "UTC" }).format(bucketDate(bucket))
}

/** Monday is 0. */
export function weekdayOf(bucket: string): number {
  return (bucketDate(bucket).getUTCDay() + 6) % 7
}

/** "Mon" or "Monday" for a weekday (Monday is 0) in the UI language. 1 January 2024 was a Monday. */
export function weekdayName(day: number, style: "short" | "long"): string {
  const name = new Intl.DateTimeFormat(intlTag(currentLanguage()), { weekday: style, timeZone: "UTC" }).format(new Date(Date.UTC(2024, 0, 1 + day)))
  return style === "short" ? name.replace(/\.$/, "").slice(0, 3) : name
}

/** Sums `value` per weekday, Monday first. */
export function perWeekday<T extends { date: string }>(rows: T[], value: (row: T) => number): number[] {
  const sums = Array.from({ length: 7 }, () => 0)
  for (const row of rows) sums[weekdayOf(row.date)]! += value(row)
  return sums
}

/** Joins neighbouring buckets so that a chart never has more than `max` marks; each group keeps its first day. */
export function groupBuckets<T extends { date: string }>(rows: T[], max: number): { date: string; rows: T[] }[] {
  const size = Math.max(1, Math.ceil(rows.length / max))
  const groups: { date: string; rows: T[] }[] = []
  // Counted from the end, so that the newest group is always complete.
  for (let end = rows.length; end > 0; end -= size) {
    const part = rows.slice(Math.max(0, end - size), end)
    groups.unshift({ date: part[0]!.date, rows: part })
  }
  return groups
}
