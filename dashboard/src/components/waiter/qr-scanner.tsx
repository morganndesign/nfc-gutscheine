"use client"

import { useEffect, useRef, useState } from "react"
import { Loader2 } from "lucide-react"
import { tr } from "@/lib/i18n"

interface DetectedBarcode {
  rawValue: string
}
interface BarcodeDetectorLike {
  detect(source: CanvasImageSource): Promise<DetectedBarcode[]>
}
declare global {
  interface Window {
    BarcodeDetector?: new (options?: { formats: string[] }) => BarcodeDetectorLike
  }
}

/** A camera is all that is needed: without the browser's own BarcodeDetector (Safari, Firefox) jsQR reads the frames. */
export function isQrScanSupported(): boolean {
  return typeof window !== "undefined" && !!navigator.mediaDevices?.getUserMedia
}

/** The browser's BarcodeDetector where there is one, otherwise jsQR (loaded only then) on a canvas copy of the frame. */
async function makeDetector(): Promise<BarcodeDetectorLike> {
  const Native = window.BarcodeDetector
  if (Native) return new Native({ formats: ["qr_code"] })
  const { default: jsQR } = await import("jsqr")
  const canvas = document.createElement("canvas")
  const ctx = canvas.getContext("2d", { willReadFrequently: true })
  return {
    async detect(source) {
      const video = source as HTMLVideoElement
      // Scaled down: enough for a QR held to the camera, and fast on every frame.
      const scale = Math.min(1, 640 / Math.max(video.videoWidth, video.videoHeight, 1))
      canvas.width = Math.round(video.videoWidth * scale)
      canvas.height = Math.round(video.videoHeight * scale)
      if (!ctx || !canvas.width || !canvas.height) return []
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height)
      const hit = jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height, { inversionAttempts: "dontInvert" })
      return hit ? [{ rawValue: hit.data }] : []
    },
  }
}

/** Camera QR scanner: native BarcodeDetector, or jsQR where the browser has none (Safari on Mac). */
export function QrScanner({ onResult, onError }: { onResult: (value: string) => void; onError: (message: string) => void }) {
  const videoRef = useRef<HTMLVideoElement>(null)
  const [ready, setReady] = useState(false)
  // The camera starts once per mount; the latest callbacks are read through refs so that a re-render of the
  // parent never restarts (and races) the camera.
  const onResultRef = useRef(onResult)
  const onErrorRef = useRef(onError)
  useEffect(() => {
    onResultRef.current = onResult
    onErrorRef.current = onError
  })

  useEffect(() => {
    let stream: MediaStream | null = null
    let timer: ReturnType<typeof setInterval> | null = null
    let stopped = false

    const start = async () => {
      try {
        if (!navigator.mediaDevices?.getUserMedia) {
          onErrorRef.current(tr("waiter.qr.unsupported"))
          return
        }
        const detector = await makeDetector()
        const acquired = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" }, audio: false })
        if (stopped) {
          // Unmounted while the permission prompt was open: release the camera at once.
          acquired.getTracks().forEach((t) => t.stop())
          return
        }
        stream = acquired
        const video = videoRef.current
        if (!video) return
        video.srcObject = stream
        await video.play()
        if (stopped) return
        setReady(true)
        timer = setInterval(async () => {
          if (stopped || video.readyState < 2) return
          try {
            const codes = await detector.detect(video)
            const hit = codes[0]?.rawValue
            if (hit && !stopped) {
              stopped = true
              onResultRef.current(hit)
            }
          } catch {
            /* frame not decodable — keep trying */
          }
        }, 200)
      } catch (e) {
        if (stopped) return
        // Browser error texts are English only: show our own.
        onErrorRef.current(tr(e instanceof Error && e.name === "NotAllowedError" ? "waiter.qr.denied" : "waiter.qr.unavailable"))
      }
    }

    void start()
    return () => {
      stopped = true
      if (timer) clearInterval(timer)
      stream?.getTracks().forEach((t) => t.stop())
    }
  }, [])

  return (
    <div className="relative aspect-square w-full overflow-hidden rounded-3xl bg-black">
      <video ref={videoRef} className="size-full object-cover" playsInline muted />
      {!ready ? (
        <div className="absolute inset-0 flex items-center justify-center text-white">
          <Loader2 className="size-6 animate-spin" />
        </div>
      ) : (
        <div className="pointer-events-none absolute inset-[18%] rounded-3xl border-4 border-white/80" />
      )}
    </div>
  )
}
