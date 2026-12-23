/** A small picture of a voucher in front of its number: blue for digital, black for a plastic card. */
export function MiniCard({ plastic, muted }: { plastic: boolean; muted: boolean }) {
  return <span className="gx-mini" data-look={plastic ? "card" : undefined} data-muted={muted || undefined} aria-hidden="true" />
}
