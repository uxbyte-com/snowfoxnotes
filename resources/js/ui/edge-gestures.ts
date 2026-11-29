/**
 * The swipe gestures at the screen edge, all handled in one place:
 *
 * - in the note list the left edge pulls in the drawer (`--drawer`),
 * - in the editor it goes back one level (`--swipe`),
 * - an open drawer can be pushed back to the left anywhere.
 *
 * During the gesture transitions are off and the offset hangs on a CSS
 * variable; on release the transitions come back and finish the movement –
 * which is why flipping the state is all that is needed here.
 */
import { EDGE_WIDTH, swallowNextClick } from '../lib/gestures'
import { haptic } from '../lib/haptics'
import { Selector } from '../lib/dom-contract'
import { cancelPendingDrag } from './dragdrop'

/** At the edge, this much movement claims the gesture. */
const LOCK_DISTANCE = 8
/** Further inside a clearer intention is needed, otherwise it gets in the way of scrolling. */
const INNER_LOCK_DISTANCE = 26
/** Inside, the swipe must be clearly more horizontal than vertical. */
const INNER_DIRECTION_RATIO = 1.5
/** Elements that need horizontal swiping themselves. */
const OWN_SWIPE = `${Selector.editorToolbar}, input, textarea, .ProseMirror table, .ProseMirror .tableWrapper, .ProseMirror pre, .note-diagram, ${Selector.pdfHost}`
/** Vertical movement beyond this (before locking) means scrolling. */
const ABORT_DISTANCE = 12
/** Released past this share of the way – or faster than the velocity – the gesture completes. */
const COMMIT_RATIO = 0.32
const COMMIT_VELOCITY = 0.4
/** Whoever swipes out of a note often swipes again right away – do not open the drawer then. */
const BACK_COOLDOWN_MS = 600
const FALLBACK_DRAWER_WIDTH = 300

type Mode = 'back' | 'open' | 'close'

export interface EdgeGestureOptions {
  enabled: () => boolean
  canGoBack: () => boolean
  drawerOpen: () => boolean
  onBack: () => void
  onOpenDrawer: () => void
  onCloseDrawer: () => void
}

interface Gesture {
  mode: Mode
  atEdge: boolean
  x: number
  y: number
  time: number
  locked: boolean
  distance: number
  progress: number
}

function clampUnit(value: number): number {
  return Math.max(0, Math.min(1, value))
}

export function installEdgeGestures(node: HTMLElement, options: EdgeGestureOptions): void {
  new EdgeGestures(node, options).install()
}

class EdgeGestures {
  private gesture: Gesture | null = null
  private lastBack = 0

  constructor(
    private readonly node: HTMLElement,
    private readonly options: EdgeGestureOptions,
  ) {}

  install(): void {
    this.node.addEventListener('pointerdown', this.onPointerDown)
    /*
     * Tracking uses touch events: as soon as the browser claims a touch for
     * itself it sends `pointercancel` – the gesture would break off midway.
     */
    window.addEventListener('touchmove', this.onTouchMove, { passive: false })
    window.addEventListener('touchend', this.onTouchEnd)
    window.addEventListener('touchcancel', this.onTouchEnd)
  }

  private clear(): void {
    this.gesture = null
    delete this.node.dataset.swiping
    delete this.node.dataset.drawing
    this.node.style.removeProperty('--swipe')
    this.node.style.removeProperty('--drawer')
  }

  private drawerWidth(): number {
    return this.node.querySelector(Selector.sidebar)?.clientWidth || FALLBACK_DRAWER_WIDTH
  }

  private modeFor(atEdge: boolean, target: EventTarget | null): Mode | null {
    if (this.options.drawerOpen()) return 'close'
    const ownGesture = target instanceof Element && target.closest(OWN_SWIPE) !== null
    if (!atEdge && ownGesture) return null
    if (this.options.canGoBack()) return 'back'
    return performance.now() - this.lastBack < BACK_COOLDOWN_MS ? null : 'open'
  }

  private readonly onPointerDown = (event: PointerEvent): void => {
    if (!this.options.enabled() || event.pointerType !== 'touch') return
    if (document.documentElement.dataset.locked) return
    const atEdge = event.clientX <= EDGE_WIDTH
    const mode = this.modeFor(atEdge, event.target)
    if (!mode) return
    this.gesture = {
      mode,
      atEdge,
      x: event.clientX,
      y: event.clientY,
      time: performance.now(),
      locked: false,
      distance: 0,
      progress: mode === 'close' ? 1 : 0,
    }
  }

  /** Decides whether the movement so far claims the gesture; drops it when it is a scroll. */
  private tryLock(gesture: Gesture, dx: number, dy: number, forward: number): boolean {
    if (Math.abs(dy) > ABORT_DISTANCE && Math.abs(dy) > Math.abs(dx)) {
      this.gesture = null
      return false
    }
    const unclearInside =
      !gesture.atEdge && (forward < INNER_LOCK_DISTANCE || Math.abs(dy) * INNER_DIRECTION_RATIO > Math.abs(dx))
    if (unclearInside || forward < LOCK_DISTANCE) return false
    gesture.locked = true
    cancelPendingDrag()
    this.node.dataset[gesture.mode === 'back' ? 'swiping' : 'drawing'] = 'true'
    haptic('tap')
    return true
  }

  private readonly onTouchMove = (event: TouchEvent): void => {
    const gesture = this.gesture
    const touch = event.touches[0]
    if (!gesture || !touch) return
    const dx = touch.clientX - gesture.x
    const dy = touch.clientY - gesture.y
    const forward = gesture.mode === 'close' ? -dx : dx
    if (gesture.atEdge && gesture.mode !== 'close') event.preventDefault()
    if (!gesture.locked && !this.tryLock(gesture, dx, dy, forward)) return

    event.preventDefault()
    gesture.distance = forward
    if (gesture.mode === 'back') {
      gesture.progress = clampUnit(dx / Math.max(1, this.node.clientWidth))
      this.node.style.setProperty('--swipe', String(gesture.progress))
    } else {
      const width = this.drawerWidth()
      gesture.progress = clampUnit(gesture.mode === 'open' ? dx / width : 1 + dx / width)
      this.node.style.setProperty('--drawer', String(gesture.progress))
    }
  }

  private readonly onTouchEnd = (event: TouchEvent): void => {
    const gesture = this.gesture
    if (!gesture) return
    const { mode, locked, distance, progress } = gesture
    const speed = distance / Math.max(1, performance.now() - gesture.time)
    this.clear()
    if (!locked) return
    if (event.cancelable) event.preventDefault()
    swallowNextClick()
    const travelled = mode === 'close' ? 1 - progress : progress
    if (travelled <= COMMIT_RATIO && speed <= COMMIT_VELOCITY) return
    this.complete(mode)
  }

  private complete(mode: Mode): void {
    if (mode === 'back') {
      this.lastBack = performance.now()
      this.options.onBack()
    } else if (mode === 'open') this.options.onOpenDrawer()
    else this.options.onCloseDrawer()
  }
}
