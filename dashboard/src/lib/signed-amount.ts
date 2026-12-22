/**
 * A typed correction such as "2", "+1", "-1" or "− 1" (keyboards may turn a minus into a dash) as a whole number;
 * null while it is empty, zero or not a number.
 */
export function parseSignedAmount(input: string): number | null {
  const match = /^([+-]?)(\d{1,6})$/.exec(input.replace(/\s/g, "").replace(/[\u2010-\u2015\u2212]/g, "-"))
  if (!match) return null
  const value = Number(match[2])
  if (value === 0) return null
  return match[1] === "-" ? -value : value
}
