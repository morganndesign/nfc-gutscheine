import type { PointerEvent } from "react"

/** Leans a card towards the mouse; put the handlers on the element that reads --rx and --ry. */
export const tilt = {
  onPointerMove(event: PointerEvent<HTMLElement>) {
    if (event.pointerType !== "mouse") return
    const box = event.currentTarget.getBoundingClientRect()
    const x = (event.clientX - box.left) / box.width - 0.5
    const y = (event.clientY - box.top) / box.height - 0.5
    event.currentTarget.style.setProperty("--ry", `${(x * 10).toFixed(1)}deg`)
    event.currentTarget.style.setProperty("--rx", `${(-y * 10).toFixed(1)}deg`)
  },
  onPointerLeave(event: PointerEvent<HTMLElement>) {
    event.currentTarget.style.setProperty("--ry", "0deg")
    event.currentTarget.style.setProperty("--rx", "0deg")
  },
}
