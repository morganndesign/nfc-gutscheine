/** An SVG string (e.g. a QR code from the API) as an image source the page's content policy allows (data:). */
export function svgDataUrl(svg: string): string {
  const bytes = new TextEncoder().encode(svg)
  let binary = ""
  bytes.forEach((b) => (binary += String.fromCharCode(b)))
  return `data:image/svg+xml;base64,${btoa(binary)}`
}
