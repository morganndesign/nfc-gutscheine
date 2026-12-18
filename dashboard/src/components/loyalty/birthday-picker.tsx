"use client"

import { useState } from "react"
import { useI18n } from "@/lib/i18n"

const SELECT_CLASS =
  "border-input focus-visible:border-ring focus-visible:ring-ring/50 dark:bg-input/30 h-9 min-w-0 rounded-lg border bg-transparent px-2 text-base outline-none focus-visible:ring-3 md:text-sm"

function daysIn(year: number, month: number): number {
  // Without a year yet, allow 29 February.
  return new Date(year || 2000, month, 0).getDate()
}

/**
 * Birthday as three dropdowns (day, month, year) instead of `<input type="date">`: on phones the native date
 * picker opens on today's month, and picking a year decades back is hidden or impossible (reported 2026-12-18).
 * Native `<select>`s open the phone's own wheel / list. Emits "YYYY-MM-DD" once all three are chosen, else "".
 */
export function BirthdayPicker({ id, onChange }: { id?: string; onChange: (value: string) => void }) {
  const { t, language } = useI18n()
  const [day, setDay] = useState(0)
  const [month, setMonth] = useState(0)
  const [year, setYear] = useState(0)

  const thisYear = new Date().getFullYear()
  const years = Array.from({ length: thisYear - 1900 }, (_, i) => thisYear - i)
  const monthNames = Array.from({ length: 12 }, (_, i) => new Intl.DateTimeFormat(language, { month: "long" }).format(new Date(2000, i, 1)))
  const maxDay = month ? daysIn(year, month) : 31

  function update(d: number, m: number, y: number) {
    const max = m ? daysIn(y, m) : 31
    const dd = d > max ? max : d
    setDay(dd)
    setMonth(m)
    setYear(y)
    onChange(dd && m && y ? `${y}-${String(m).padStart(2, "0")}-${String(dd).padStart(2, "0")}` : "")
  }

  return (
    <div className="grid grid-cols-[1fr_2fr_1.4fr] gap-2">
      <select
        id={id}
        aria-label={t("loyalty.join.day")}
        autoComplete="bday-day"
        className={SELECT_CLASS}
        value={day}
        onChange={(e) => update(Number(e.target.value), month, year)}
      >
        <option value={0}>{t("loyalty.join.day")}</option>
        {Array.from({ length: maxDay }, (_, i) => i + 1).map((d) => (
          <option key={d} value={d}>
            {d}
          </option>
        ))}
      </select>
      <select
        aria-label={t("loyalty.join.month")}
        autoComplete="bday-month"
        className={SELECT_CLASS}
        value={month}
        onChange={(e) => update(day, Number(e.target.value), year)}
      >
        <option value={0}>{t("loyalty.join.month")}</option>
        {monthNames.map((name, i) => (
          <option key={name} value={i + 1}>
            {name}
          </option>
        ))}
      </select>
      <select
        aria-label={t("loyalty.join.year")}
        autoComplete="bday-year"
        className={SELECT_CLASS}
        value={year}
        onChange={(e) => update(day, month, Number(e.target.value))}
      >
        <option value={0}>{t("loyalty.join.year")}</option>
        {years.map((y) => (
          <option key={y} value={y}>
            {y}
          </option>
        ))}
      </select>
    </div>
  )
}
