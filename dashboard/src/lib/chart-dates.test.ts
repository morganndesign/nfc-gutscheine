import assert from "node:assert/strict"
import { test } from "node:test"
import { groupBuckets, perWeekday, weekdayOf } from "./chart-dates.ts"

test("weekdays start on Monday and ignore the browser's timezone", () => {
  assert.equal(weekdayOf("2026-12-21"), 0)
  assert.equal(weekdayOf("2026-12-27"), 6)
})

test("values are summed per weekday", () => {
  const rows = [
    { date: "2026-12-21", n: 2 },
    { date: "2026-12-28", n: 3 },
    { date: "2026-12-27", n: 1 },
  ]
  assert.deepEqual(
    perWeekday(rows, (r) => r.n),
    [5, 0, 0, 0, 0, 0, 1],
  )
})

test("neighbouring days are joined from the end and nothing is lost", () => {
  const rows = Array.from({ length: 30 }, (_, i) => ({ date: `2026-11-${String(i + 1).padStart(2, "0")}` }))
  const groups = groupBuckets(rows, 15)
  assert.equal(groups.length, 15)
  assert.equal(groups[0]!.date, "2026-11-01")
  assert.equal(groups.flatMap((g) => g.rows).length, 30)
  assert.equal(groupBuckets(rows.slice(0, 7), 15).length, 7)
  assert.deepEqual(
    groupBuckets(rows, 4).map((g) => g.rows.length),
    [6, 8, 8, 8],
  )
  assert.deepEqual(groupBuckets([], 4), [])
})
