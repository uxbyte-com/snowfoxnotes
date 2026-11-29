/**
 * Pulling the assistant in from the right edge (phones), and pushing it back.
 *
 * The panel position hangs on the CSS variable `--chat` (0 = gone, 1 = open)
 * on `<html>`; `data-chat-drag` switches transitions off while the finger is
 * down.
 */
import { EDGE_WIDTH } from '../lib/gestures'
import { haptic } from '../lib/haptics'
import { Selector } from '../lib/dom-contract'
import { isCompact } from '../lib/viewport'

/** Vertical movement beyond this (before locking) means scrolling. */
const ABORT_DISTANCE = 12
const EDGE_LOCK_DISTANCE = 8
const INNER_LOCK_DISTANCE = 26
/** Opening sticks beyond this share, closing below the other. */
const OPEN_THRESHOLD = 0.3
const CLOSE_THRESHOLD = 0.7
/** Matches the CSS transition of the panel. */
const HIDE_DELAY_MS = 360

type Mode = 'open' | 'close'

interface Swipe {
  x: number
  y: number
  atEdge: boolean
  locked: boolean
  mode: Mode
}

export interface AssistantPanel {
  isOpen(): boolean
  show(): void
  hide(): void
}

function setPosition(value: number): void {
  document.documentElement.style.setProperty('--chat', String(value))
}

/** Installs the gesture on `window`; returns the function that removes it again. */
export function installAssistantSwipe(panel: AssistantPanel): () => void {
  let swipe: Swipe | null = null

  const start = (event: TouchEvent) => {
    const touch = event.touches[0]
    if (!isCompact() || event.touches.length > 1 || !touch) return
    // Beneath a dialog or the PDF writing view the edge belongs to them (a pen stroke must not pull the panel in).
    if (document.documentElement.dataset.locked === 'all') return
    const atEdge = touch.clientX >= window.innerWidth - EDGE_WIDTH
    if (!panel.isOpen() && !atEdge) return
    if (document.querySelector(Selector.app)?.getAttribute('data-drawer') === 'open') return
    swipe = { x: touch.clientX, y: touch.clientY, atEdge, locked: false, mode: panel.isOpen() ? 'close' : 'open' }
  }

  const move = (event: TouchEvent) => {
    const touch = event.touches[0]
    if (!swipe || !touch) return
    const dx = touch.clientX - swipe.x
    const dy = touch.clientY - swipe.y
    const forward = swipe.mode === 'open' ? -dx : dx
    if (!swipe.locked) {
      if (Math.abs(dy) > ABORT_DISTANCE && Math.abs(dy) > Math.abs(dx)) {
        swipe = null
        return
      }
      if (forward < (swipe.atEdge ? EDGE_LOCK_DISTANCE : INNER_LOCK_DISTANCE)) return
      swipe.locked = true
      haptic('tap')
    }
    if (event.cancelable) event.preventDefault()
    const share = Math.max(0, Math.min(1, forward / window.innerWidth))
    if (swipe.mode === 'open' && !panel.isOpen()) panel.show()
    document.documentElement.dataset.chatDrag = 'true'
    setPosition(swipe.mode === 'open' ? share : 1 - share)
  }

  // Also on `touchcancel`: a system gesture (Control Center, a call) must not leave the panel half open.
  const end = () => {
    const finished = swipe
    swipe = null
    if (!finished?.locked) return
    const value = Number(document.documentElement.style.getPropertyValue('--chat') || '1')
    delete document.documentElement.dataset.chatDrag
    const keep = finished.mode === 'open' ? value > OPEN_THRESHOLD : value > CLOSE_THRESHOLD
    setPosition(keep ? 1 : 0)
    if (!keep) window.setTimeout(() => panel.hide(), HIDE_DELAY_MS)
  }

  window.addEventListener('touchstart', start, { passive: true })
  window.addEventListener('touchmove', move, { passive: false })
  window.addEventListener('touchend', end)
  window.addEventListener('touchcancel', end)

  return () => {
    window.removeEventListener('touchstart', start)
    window.removeEventListener('touchmove', move)
    window.removeEventListener('touchend', end)
    window.removeEventListener('touchcancel', end)
  }
}
