import assert from "node:assert/strict"
import { test } from "node:test"
import { parseSignedAmount } from "./signed-amount.ts"

test("a correction may be typed with a plus, a minus or neither", () => {
  assert.equal(parseSignedAmount("+1"), 1)
  assert.equal(parseSignedAmount("1"), 1)
  assert.equal(parseSignedAmount("-2"), -2)
  assert.equal(parseSignedAmount(" + 3 "), 3)
})

test("a dash typed by the keyboard counts as a minus", () => {
  assert.equal(parseSignedAmount("−1"), -1)
  assert.equal(parseSignedAmount("–1"), -1)
})

test("empty, zero and anything else is not a correction", () => {
  for (const input of ["", "+", "-", "0", "-0", "1.5", "abc", "+1 / -1", "--1"]) assert.equal(parseSignedAmount(input), null, input)
})
