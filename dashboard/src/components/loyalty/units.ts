import type { LoyaltyProgramType } from "@/lib/api/types"
import type { Translate } from "@/lib/i18n"

/** "3 stamps" or "120 points", in the program's unit. */
export function loyaltyAmount(t: Translate, type: LoyaltyProgramType | undefined, count: number): string {
  return t(type === "points" ? "loyalty.unit.points" : "loyalty.unit.stamps", { count })
}

/** Points for a bill (minor units), as the server books them: whole points, rounded down. */
export function pointsFor(spend: number, pointsPerUnit: number): number {
  return Math.floor((spend * pointsPerUnit) / 100)
}
