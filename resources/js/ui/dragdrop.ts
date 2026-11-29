/**
 * Drag and drop on pointer events – for mouse, stylus and finger.
 *
 * Whatever carries `data-drag` can be dragged onto a `data-dnd-zone` (see
 * drop-targets.ts). The server executes the drop: at the end a Livewire event
 * `dnd-drop` goes out.
 *
 * Two stages for the finger, as on the iPhone: after a short hold dragging is
 * armed. Whoever keeps resting gets the context menu instead.
 */
import { AppEvent, LivewireEvent, dispatchLivewire, emit } from '../lib/events'
import { swallowNextClick } from '../lib/gestures'
import { haptic } from '../lib/haptics'
import { canWrite } from '../lib/role'
import { AutoScroll } from './drag-autoscroll'
import { h, iconElement } from './dom'
import { confirmDrop } from './audience'
import { findDropTarget, parseDragItem, type DragItem, type DropTarget } from './drop-targets'

interface Pending {
  item: DragItem
  source: HTMLElement
  startX: number
  startY: number
  touch: boolean
  armed: boolean
  holdTimer?: number
  menuTimer?: number
}

/** Mouse and stylus: this many pixels of movement start a drag. */
const POINTER_THRESHOLD = 4
/** Finger: holding this long arms the drag … */
const TOUCH_ARM_MS = 300
/** … and holding this long opens the context menu instead. */
const TOUCH_MENU_MS = 520
/** Finger: moving further than this before the hold means scrolling. */
const TOUCH_CANCEL_DISTANCE = 12
/** Hovering over a collapsed folder expands it. */
const EXPAND_DELAY_MS = 600

function dragPreview(item: DragItem): HTMLDivElement {
  const icon = iconElement(item.kind === 'folder' ? 'folder' : 'note')
  if (item.color) icon.style.color = item.color
  return h(
    'div',
    { class: 'drag-layer', 'aria-hidden': 'true' },
    h('div', { class: 'drag-chip drag-chip--blocked' }, icon, h('span', {}, item.label)),
  )
}

class DragDrop {
  private pending: Pending | null = null
  private active: DragItem | null = null
  private activeSource: HTMLElement | null = null
  private target: DropTarget | null = null
  private preview: HTMLDivElement | null = null
  private line: HTMLDivElement | null = null
  private expandTimer: number | undefined
  private expandZone: string | null = null
  private readonly autoScroll = new AutoScroll()

  install(): void {
    document.addEventListener('pointerdown', this.onPointerDown)
    window.addEventListener('pointermove', this.onPointerMove, { passive: false })
    window.addEventListener('pointerup', this.onPointerUp)
    window.addEventListener('pointercancel', () => this.finish(false))
    window.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && this.active) this.finish(false)
    })
    // While dragging the page must not scroll along (iOS needs passive: false).
    document.addEventListener(
      'touchmove',
      (event) => {
        if (this.active) event.preventDefault()
      },
      { passive: false },
    )
  }

  /** Cancels a drag that is armed but not started yet – e.g. on a sideways swipe. */
  cancelPending(): void {
    if (!this.active) this.clearPending()
  }

  private clearPending(): void {
    if (!this.pending) return
    window.clearTimeout(this.pending.holdTimer)
    window.clearTimeout(this.pending.menuTimer)
    this.pending = null
  }

  private findTarget(x: number, y: number): DropTarget | null {
    return this.active ? findDropTarget(this.active, x, y) : null
  }

  private showTarget(next: DropTarget | null): void {
    if (next?.element === this.target?.element && next?.edge === this.target?.edge) return
    this.target?.element.classList.remove('row--drop-into', 'sidebar__section-title--drop')
    this.line?.remove()
    this.line = null
    this.target = next
    this.preview?.querySelector('.drag-chip')?.classList.toggle('drag-chip--blocked', !next)
    if (!next) return
    if (next.edge === 'into') {
      next.element.classList.add(next.element.matches('h2, h3') ? 'sidebar__section-title--drop' : 'row--drop-into')
    } else {
      this.line = h('div', { class: 'drop-line', 'aria-hidden': 'true' })
      // Folder rows are indented by depth (CSS `--depth`); the line follows that indent.
      this.line.style.marginLeft = next.element.matches('.row--folder')
        ? getComputedStyle(next.element).paddingLeft
        : '12px'
      if (next.edge === 'before') next.element.before(this.line)
      else next.element.after(this.line)
    }
    this.scheduleExpand(next)
  }

  private scheduleExpand(next: DropTarget): void {
    const zone = next.edge === 'into' ? next.zone : null
    if (zone === this.expandZone) return
    window.clearTimeout(this.expandTimer)
    this.expandZone = zone
    if (!zone || next.element.dataset.expandable !== 'true') return
    this.expandTimer = window.setTimeout(() => {
      emit(AppEvent.dndExpand, undefined, { target: next.element, bubbles: true })
    }, EXPAND_DELAY_MS)
  }

  private movePreview(x: number, y: number): void {
    if (this.preview) this.preview.style.transform = `translate3d(${x}px, ${y}px, 0)`
  }

  private start(item: DragItem, source: HTMLElement, x: number, y: number): void {
    this.active = item
    this.activeSource = source
    document.body.classList.add('is-dragging')
    source.classList.add(item.kind === 'folder' ? 'row--dragging' : 'note-card--dragging')
    document.documentElement.dataset.dragging = item.kind
    emit(AppEvent.dndState, { kind: item.kind })
    this.preview = dragPreview(item)
    document.body.append(this.preview)
    this.movePreview(x, y)
  }

  private finish(dropped: boolean): void {
    const dragged = this.active
    const finalTarget = this.target
    this.clearPending()
    this.showTarget(null)
    window.clearTimeout(this.expandTimer)
    this.expandZone = null
    this.active = null
    this.activeSource?.classList.remove('row--dragging', 'note-card--dragging')
    this.activeSource = null
    this.preview?.remove()
    this.preview = null
    this.autoScroll.stop()
    document.body.classList.remove('is-dragging')
    delete document.documentElement.dataset.dragging
    if (!dragged) return
    emit(AppEvent.dndState, { kind: null })
    swallowNextClick()
    if (!dropped || !finalTarget) return
    haptic('impact')
    // Out of a restricted folder to more people? Ask first (resources/js/ui/audience.ts).
    void confirmDrop(dragged, finalTarget.zone, finalTarget.edge).then((ok) => {
      if (!ok) return
      dispatchLivewire(LivewireEvent.dndDrop, {
        kind: dragged.kind,
        id: dragged.id,
        zone: finalTarget.zone,
        edge: finalTarget.edge,
      })
    })
  }

  private readonly onPointerDown = (event: PointerEvent): void => {
    if (event.button !== 0 && event.pointerType === 'mouse') return
    if (!(event.target instanceof Element)) return
    const origin = event.target
    const source = origin.closest<HTMLElement>('[data-drag]')
    if (!source || source.dataset.drag === '') return
    // In selection mode a tap selects instead of dragging.
    if (source.closest('[data-selecting]')) return
    // Buttons and inputs inside the row stay usable.
    if (origin.closest('[data-dnd-ignore], input, textarea')) return
    const item = parseDragItem(source)
    if (!item) return
    const touch = event.pointerType === 'touch'
    const waiting: Pending = { item, source, startX: event.clientX, startY: event.clientY, touch, armed: false }
    if (touch) this.armByHolding(waiting, event.clientX, event.clientY)
    this.pending = waiting
  }

  /** Finger: hold to arm the drag, keep holding for the context menu. */
  private armByHolding(waiting: Pending, clientX: number, clientY: number): void {
    waiting.holdTimer = window.setTimeout(() => {
      if (this.pending !== waiting) return
      waiting.armed = true
      haptic('tap')
    }, TOUCH_ARM_MS)
    waiting.menuTimer = window.setTimeout(() => {
      if (this.pending !== waiting) return
      this.clearPending()
      haptic('select')
      swallowNextClick()
      // The same menu as a right click.
      waiting.source.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, clientX, clientY }))
    }, TOUCH_MENU_MS)
  }

  /** Whether the pointer moved far enough (and, for fingers, after arming) to start dragging. */
  private shouldStart(waiting: Pending, event: PointerEvent): boolean {
    const distance = Math.hypot(event.clientX - waiting.startX, event.clientY - waiting.startY)
    if (waiting.touch) {
      if (distance <= TOUCH_CANCEL_DISTANCE) return false
      // Before the hold, movement means scrolling; after it, dragging.
      this.clearPending()
      return waiting.armed
    }
    if (distance < POINTER_THRESHOLD) return false
    this.clearPending()
    return true
  }

  private readonly onPointerMove = (event: PointerEvent): void => {
    const waiting = this.pending
    if (waiting && !this.active && this.shouldStart(waiting, event)) {
      this.start(waiting.item, waiting.source, event.clientX, event.clientY)
    }
    if (!this.active) return
    event.preventDefault()
    this.movePreview(event.clientX, event.clientY)
    this.autoScroll.update(event.clientX, event.clientY)
    this.showTarget(this.findTarget(event.clientX, event.clientY))
  }

  private readonly onPointerUp = (): void => {
    if (this.pending && !this.active) {
      this.clearPending()
      return
    }
    this.finish(true)
  }
}

const dragDrop = new DragDrop()

export function installDragDrop(): void {
  // Readers rearrange nothing.
  if (!canWrite()) return
  dragDrop.install()
}

export function cancelPendingDrag(): void {
  dragDrop.cancelPending()
}
