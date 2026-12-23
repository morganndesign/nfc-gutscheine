/** The GiftCard Pro sign: a ticket on a rounded square. */
export function BrandMark({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 34 34" className={className} aria-hidden="true">
      <rect width="34" height="34" rx="11" fill="var(--foreground)" />
      <path d="M8 13a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2.2 2.2 0 0 0 0 4v2a2 2 0 0 1-2 2H10a2 2 0 0 1-2-2v-2a2.2 2.2 0 0 0 0-4z" fill="var(--background)" />
    </svg>
  )
}
