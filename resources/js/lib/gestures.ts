import { haptic } from './haptics'

/**
 * The strip along each screen edge that belongs to the **screen's** gestures:
 * back and drawer on the left, the assistant on the right.
 */
export const EDGE_WIDTH = 44

/** How long a finger must rest before a long press opens a menu. */
const LONG_PRESS_MS = 520
/** Movement beyond this many pixels turns a long press into a scroll. */
const LONG_PRESS_TOLERANCE = 10

/**
 * After a gesture – swipe, hold, drag – the browser still fires a click on the
 * element underneath. This swallows that one click, so a swiped note does not
 * open as a side effect.
 */
export function swallowNextClick(): void {
  const stop = (event: MouseEvent) => {
    event.stopPropagation()
    event.preventDefault()
  }
  document.addEventListener('click', stop, { capture: true, once: true })
  window.setTimeout(() => document.removeEventListener('click', stop, { capture: true }), 350)
}

export interface Point {
  clientX: number
  clientY: number
}

/** Long press for rows without drag mechanics (labels): opens `open` at the touch point. */
export function longPress(event: PointerEvent, open: (point: Point) => void): void {
  if (event.pointerType !== 'touch') return
  const start = { x: event.clientX, y: event.clientY }
  const timer = window.setTimeout(() => {
    haptic('select')
    swallowNextClick()
    open({ clientX: start.x, clientY: start.y })
  }, LONG_PRESS_MS)
  const cancel = (next: PointerEvent) => {
    if (
      next.type === 'pointermove' &&
      Math.hypot(next.clientX - start.x, next.clientY - start.y) < LONG_PRESS_TOLERANCE
    )
      return
    window.clearTimeout(timer)
    window.removeEventListener('pointermove', cancel)
    window.removeEventListener('pointerup', cancel)
    window.removeEventListener('pointercancel', cancel)
  }
  window.addEventListener('pointermove', cancel)
  window.addEventListener('pointerup', cancel)
  window.addEventListener('pointercancel', cancel)
}
