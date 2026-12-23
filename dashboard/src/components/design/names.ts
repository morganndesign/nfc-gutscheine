import type { GuestNames } from "@/lib/api/types"
import type { Translate } from "@/lib/i18n"

/** "Lena, Paul, Ana and 3 more". */
export function guestNames(t: Translate, guests: GuestNames): string {
  const more = guests.count - guests.names.length
  const names = guests.names.join(", ")
  return more > 0 && names ? t("insights.namesMore", { names, count: more }) : names
}
