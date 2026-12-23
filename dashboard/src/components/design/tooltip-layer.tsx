"use client"

import { useEffect, useRef } from "react"

/** One tooltip for every chart: it follows the pointer over any element with a data-tip attribute. */
export function TooltipLayer() {
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const tip = ref.current
    if (!tip) return
    const move = (event: PointerEvent) => {
      const target = event.target instanceof Element ? event.target.closest<HTMLElement>("[data-tip]") : null
      const text = target?.dataset.tip
      if (!text) {
        tip.dataset.on = "false"
        return
      }
      if (tip.textContent !== text) tip.textContent = text
      const half = tip.offsetWidth / 2 + 8
      tip.style.left = `${Math.min(Math.max(event.clientX, half), window.innerWidth - half)}px`
      tip.style.top = `${Math.max(event.clientY, 64)}px`
      tip.dataset.on = "true"
    }
    const hide = () => {
      tip.dataset.on = "false"
    }
    document.addEventListener("pointermove", move, { passive: true })
    document.addEventListener("pointerdown", move, { passive: true })
    document.addEventListener("scroll", hide, { passive: true, capture: true })
    return () => {
      document.removeEventListener("pointermove", move)
      document.removeEventListener("pointerdown", move)
      document.removeEventListener("scroll", hide, { capture: true })
    }
  }, [])
  return <div ref={ref} className="gx-tip" aria-hidden="true" />
}
