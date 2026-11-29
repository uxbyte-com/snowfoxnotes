/**
 * Pinch to zoom – and pan at the same time.
 *
 * That is how it works on paper too: you grab the page at two spots and pull
 * them apart. The point between the fingers stays put wherever the hand
 * wanders; that is the whole trick, and without it zooming feels like remote
 * control.
 *
 * During the gesture the page is only **stretched** – a transform the GPU does
 * for free. Only on release is the page re-rendered at the new size and sharp
 * again. That is why a spacer (`magnifier`) sits between the scroll area and
 * the pages: it reserves the room the stretched pages need right now, so you
 * can reach everywhere even mid-gesture.
 *
 * On the desktop the usual thing works: ⌘ or Ctrl and the wheel.
 */
import { isStylusActive, isStylusTouch } from '../lib/stylus'

/** Zooming stops here – below nobody reads, above the device struggles. */
export const MIN_ZOOM = 0.5
export const MAX_ZOOM = 4
export const ZOOM_STEP = 1.25
/** Wheel delta per full zoom step. */
const WHEEL_SENSITIVITY = 400

export function clampZoom(zoom: number): number {
  return Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, zoom))
}

interface GestureStart {
  distance: number
  zoom: number
  fx: number
  fy: number
}

interface Anchor {
  fx: number
  fy: number
  x: number
  y: number
}

export class PinchZoom {
  /** What held when the two fingers landed. */
  private gesture: GestureStart | null = null
  /** Where the grabbed point belongs after re-rendering. */
  private anchor: Anchor | null = null
  /** The zoom the gesture currently stands at. */
  private pendingZoom = 1

  /**
   * @param setZoom must rebuild the pages **immediately** at the new size and
   *   then call `afterZoom()` – no frame may be painted in between.
   */
  constructor(
    private readonly scroller: HTMLElement,
    private readonly magnifier: HTMLElement,
    private readonly content: HTMLElement,
    private readonly getZoom: () => number,
    private readonly setZoom: (zoom: number) => void,
  ) {
    scroller.addEventListener('touchstart', this.onStart, { passive: false })
    scroller.addEventListener('touchmove', this.onMove, { passive: false })
    scroller.addEventListener('touchend', this.onEnd)
    scroller.addEventListener('touchcancel', this.onEnd)
    scroller.addEventListener('wheel', this.onWheel, { passive: false })
  }

  /**
   * Re-rendering happens between two frames: stretch off, real size on – and
   * the grabbed point moves back under the finger before anyone sees it.
   */
  afterZoom(): void {
    this.resetStretch()
    const target = this.anchor
    this.anchor = null
    if (target) this.follow(target.fx, target.fy, target.x, target.y)
  }

  destroy(): void {
    this.scroller.removeEventListener('touchstart', this.onStart)
    this.scroller.removeEventListener('touchmove', this.onMove)
    this.scroller.removeEventListener('touchend', this.onEnd)
    this.scroller.removeEventListener('touchcancel', this.onEnd)
    this.scroller.removeEventListener('wheel', this.onWheel)
  }

  /** Takes the stretch back – after re-rendering or when nothing happened. */
  private resetStretch(): void {
    this.magnifier.style.width = ''
    this.magnifier.style.height = ''
    this.content.style.transform = ''
  }

  private follow(fx: number, fy: number, x: number, y: number): void {
    const box = this.content.getBoundingClientRect()
    this.scroller.scrollLeft += box.left + fx * box.width - x
    this.scroller.scrollTop += box.top + fy * box.height - y
  }

  private readonly onStart = (event: TouchEvent) => {
    const [first, second] = [event.touches[0], event.touches[1]]
    if (event.touches.length !== 2 || !first || !second) return
    // Whoever is writing is not zooming – that is the hand on the sheet.
    if (withStylus(event) || isStylusActive()) return
    const center = midpoint(first, second)
    const box = this.content.getBoundingClientRect()
    if (box.width === 0 || box.height === 0) return
    event.preventDefault()
    this.pendingZoom = this.getZoom()
    this.gesture = {
      distance: center.distance || 1,
      zoom: this.getZoom(),
      fx: (center.x - box.left) / box.width,
      fy: (center.y - box.top) / box.height,
    }
  }

  private readonly onMove = (event: TouchEvent) => {
    const start = this.gesture
    const [first, second] = [event.touches[0], event.touches[1]]
    if (!start || event.touches.length !== 2 || !first || !second) return
    if (withStylus(event)) {
      // The stylus joined in – this is no gesture any more.
      this.gesture = null
      this.resetStretch()
      return
    }
    event.preventDefault()

    const center = midpoint(first, second)
    const target = clampZoom((start.zoom * center.distance) / start.distance)
    const factor = target / start.zoom

    // Only stretch – rendering happens on release.
    this.magnifier.style.width = `${this.content.offsetWidth * factor}px`
    this.magnifier.style.height = `${this.content.offsetHeight * factor}px`
    this.content.style.transformOrigin = '0 0'
    this.content.style.transform = `scale(${factor})`

    this.follow(start.fx, start.fy, center.x, center.y)
    this.anchor = { fx: start.fx, fy: start.fy, x: center.x, y: center.y }
    this.pendingZoom = target
  }

  private readonly onEnd = (event: TouchEvent) => {
    if (!this.gesture || event.touches.length >= 2) return
    this.gesture = null
    if (this.pendingZoom !== this.getZoom()) this.setZoom(this.pendingZoom)
    else {
      this.anchor = null
      this.resetStretch()
    }
  }

  // Desktop: ⌘/Ctrl and wheel, like everywhere else.
  private readonly onWheel = (event: WheelEvent) => {
    if (!event.ctrlKey && !event.metaKey) return
    event.preventDefault()
    const box = this.content.getBoundingClientRect()
    const current = this.getZoom()
    const target = clampZoom(current * (1 - event.deltaY / WHEEL_SENSITIVITY))
    if (target === current || box.width === 0) return
    this.anchor = {
      fx: (event.clientX - box.left) / box.width,
      fy: (event.clientY - box.top) / box.height,
      x: event.clientX,
      y: event.clientY,
    }
    this.setZoom(target)
  }
}

function midpoint(a: Touch, b: Touch): { x: number; y: number; distance: number } {
  return {
    x: (a.clientX + b.clientX) / 2,
    y: (a.clientY + b.clientY) / 2,
    distance: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY),
  }
}

/** With the stylus on the glass the second point is the hand – no gesture. */
function withStylus(event: TouchEvent): boolean {
  return Array.from(event.touches).some(isStylusTouch)
}
