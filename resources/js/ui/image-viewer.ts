/**
 * Full-screen image view: double tap zooms, two fingers zoom around their
 * midpoint, pulling down closes – like the Photos app.
 */
import { t } from '../lib/i18n'
import { haptic } from '../lib/haptics'
import { lockScroll } from '../lib/scroll-lock'
import { h, iconElement } from './dom'

/** Zoom of a double tap / double click. */
const TAP_ZOOM = 2.5
const MAX_ZOOM = 5
/** Pull down this far and the image closes. */
const DISMISS_DISTANCE = 110
/** Two taps within this time are a double tap. */
const DOUBLE_TAP_MS = 300
/** A touch double tap also fires `dblclick` – ignore it for this long. */
const GHOST_DBLCLICK_MS = 500
/** Pulling fades the backdrop down to this opacity at most. */
const MIN_PULL_OPACITY = 0.3
const PULL_FADE_DISTANCE = 400

interface Point {
  x: number
  y: number
}

interface Pinch {
  distance: number
  scale: number
  offset: Point
}

export function viewImage(src: string, alt = '', onOpenNote?: () => void): void {
  new ImageViewer(src, alt, onOpenNote).open()
}

function distanceBetween(a: Point, b: Point): number {
  return Math.hypot(a.x - b.x, a.y - b.y)
}

function midpoint(a: Point, b: Point): Point {
  return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }
}

function clampZoom(zoom: number): number {
  return Math.max(1, Math.min(MAX_ZOOM, zoom))
}

class ImageViewer {
  private scale = 1
  private offset: Point = { x: 0, y: 0 }
  private pull = 0
  private dragging = false
  private readonly pointers = new Map<number, Point>()
  private pinch: Pinch | null = null
  private lastTap = 0
  private lastTouchZoom = 0
  private unlockScroll: (() => void) | null = null

  private readonly image: HTMLImageElement
  private readonly surface: HTMLDivElement
  private readonly root: HTMLDivElement

  constructor(
    src: string,
    alt: string,
    private readonly onOpenNote?: () => void,
  ) {
    this.image = h('img', { class: 'viewer__image', src, alt, draggable: 'false' })
    this.surface = h('div', { class: 'viewer__surface' }, this.image)
    this.root = h(
      'div',
      { class: 'viewer', role: 'dialog', 'aria-modal': 'true', 'aria-label': alt || t('Bild') },
      h('header', { class: 'viewer__bar' }, this.openNoteButton(), this.closeButton()),
      this.surface,
    )
    this.surface.addEventListener('pointerdown', this.onPointerDown)
    this.surface.addEventListener('pointermove', this.onPointerMove)
    this.surface.addEventListener('pointerup', this.onPointerUp)
    this.surface.addEventListener('pointercancel', this.onPointerUp)
    this.surface.addEventListener('dblclick', this.onDoubleClick)
  }

  open(): void {
    this.unlockScroll = lockScroll('all')
    window.addEventListener('keydown', this.onKey, true)
    document.body.append(this.root)
    this.render()
  }

  private close = (): void => {
    this.root.remove()
    this.unlockScroll?.()
    window.removeEventListener('keydown', this.onKey, true)
  }

  private openNoteButton(): HTMLElement {
    const openNote = this.onOpenNote
    if (!openNote) return h('span')
    return h(
      'button',
      {
        type: 'button',
        class: 'viewer__action',
        onclick: () => {
          // Close first – otherwise the image would cover the note it leads to.
          this.close()
          openNote()
        },
      },
      iconElement('note'),
      h('span', {}, t('Zur Notiz')),
    )
  }

  private closeButton(): HTMLElement {
    return h(
      'button',
      {
        type: 'button',
        class: 'viewer__action viewer__action--round',
        'aria-label': t('Schließen'),
        onclick: this.close,
      },
      iconElement('close'),
    )
  }

  private render(): void {
    this.image.style.transform = `translate(${this.offset.x}px, ${this.offset.y + this.pull}px) scale(${this.scale})`
    this.image.style.transition = this.dragging ? 'none' : 'transform 0.2s var(--ease-ios)'
    this.root.style.opacity =
      this.pull > 0 ? String(Math.max(MIN_PULL_OPACITY, 1 - this.pull / PULL_FADE_DISTANCE)) : '1'
  }

  private clampOffset(value: Point, scale: number): Point {
    const box = this.surface.getBoundingClientRect()
    const limitX = Math.max(0, (box.width * (scale - 1)) / 2)
    const limitY = Math.max(0, (box.height * (scale - 1)) / 2)
    return { x: Math.max(-limitX, Math.min(limitX, value.x)), y: Math.max(-limitY, Math.min(limitY, value.y)) }
  }

  /** Zooming around a point: what lies under the finger stays there. */
  private offsetAround(before: Point, from: number, to: number, point: Point): Point {
    const box = this.surface.getBoundingClientRect()
    const ratio = to / from
    return {
      x: (point.x - (box.left + box.width / 2)) * (1 - ratio) + before.x * ratio,
      y: (point.y - (box.top + box.height / 2)) * (1 - ratio) + before.y * ratio,
    }
  }

  private zoomTo(zoom: number, center: Point): void {
    const target = clampZoom(zoom)
    if (target === 1) {
      this.scale = 1
      this.offset = { x: 0, y: 0 }
    } else {
      this.offset = this.clampOffset(this.offsetAround(this.offset, this.scale, target, center), target)
      this.scale = target
    }
    this.render()
  }

  private toggleZoom(center: Point): void {
    this.zoomTo(this.scale > 1 ? 1 : TAP_ZOOM, center)
  }

  private readonly onKey = (event: KeyboardEvent): void => {
    if (event.key !== 'Escape') return
    event.stopPropagation()
    this.close()
  }

  private readonly onPointerDown = (event: PointerEvent): void => {
    this.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY })
    this.dragging = true
    this.surface.setPointerCapture(event.pointerId)
    const [first, second] = [...this.pointers.values()]
    if (first && second && this.pointers.size === 2) {
      this.pinch = { distance: distanceBetween(first, second), scale: this.scale, offset: this.offset }
    }
    if (event.pointerType === 'touch') this.detectDoubleTap(event)
  }

  private detectDoubleTap(event: PointerEvent): void {
    const now = performance.now()
    if (now - this.lastTap >= DOUBLE_TAP_MS) {
      this.lastTap = now
      return
    }
    this.toggleZoom({ x: event.clientX, y: event.clientY })
    this.lastTap = 0
    this.lastTouchZoom = now
  }

  private readonly onPointerMove = (event: PointerEvent): void => {
    const before = this.pointers.get(event.pointerId)
    if (!before) return
    const now = { x: event.clientX, y: event.clientY }
    this.pointers.set(event.pointerId, now)
    const [first, second] = [...this.pointers.values()]
    if (first && second && this.pinch) {
      this.pinchTo(first, second, this.pinch)
      return
    }
    const dx = now.x - before.x
    const dy = now.y - before.y
    if (this.scale > 1) this.offset = this.clampOffset({ x: this.offset.x + dx, y: this.offset.y + dy }, this.scale)
    else if (dy > 0 || this.pull > 0) this.pull = Math.max(0, this.pull + dy)
    this.render()
  }

  private pinchTo(first: Point, second: Point, pinch: Pinch): void {
    const target = clampZoom((pinch.scale * distanceBetween(first, second)) / pinch.distance)
    this.offset = this.clampOffset(
      this.offsetAround(pinch.offset, pinch.scale, target, midpoint(first, second)),
      target,
    )
    this.scale = target
    this.render()
  }

  private readonly onPointerUp = (event: PointerEvent): void => {
    this.pointers.delete(event.pointerId)
    if (this.pointers.size < 2) this.pinch = null
    if (this.pointers.size > 0) return
    this.dragging = false
    if (this.pull > DISMISS_DISTANCE) {
      haptic('tap')
      this.close()
      return
    }
    this.pull = 0
    this.render()
  }

  private readonly onDoubleClick = (event: MouseEvent): void => {
    if (performance.now() - this.lastTouchZoom < GHOST_DBLCLICK_MS) return
    this.toggleZoom({ x: event.clientX, y: event.clientY })
  }
}
