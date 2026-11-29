/**
 * The layer that is written on.
 *
 * It sits exactly over the page and is as large as it. Drawing happens in
 * **fractions of the page**, not pixels: the same stroke sits in the same
 * place on the iPad, the phone and at 300 % zoom.
 *
 * Two sheets on top of each other: the lower holds what is finished, on the
 * upper the stroke being drawn grows. Otherwise the whole page would have to
 * be repainted on every movement – with a hundred strokes that stutters, and
 * that is exactly where paper and screen part ways.
 *
 * While nothing is selected (`read`), the layer lets everything through – you
 * scroll and swipe as if it were not there.
 *
 * The sheets occupy memory only when something is on them and the page is
 * nearby: a script with a hundred annotated pages would otherwise hold two
 * hundred page-sized images in memory, two of which are visible.
 */
import { NO_PRESSURE } from '../lib/ink'
import { hasStylus, markStylusActive } from '../lib/stylus'
import { strokeId, type PageAnnotations, type Stroke } from '../lib/annotations'
import { h } from '../ui/dom'
import { paint, prepare, release } from './ink-paint'

export type InkMode = 'read' | 'pen' | 'marker' | 'eraser' | 'comment'

export interface InkTool {
  mode: InkMode
  color: string
  /** Stroke width as a fraction of the page width. */
  width: number
}

export interface InkLayerOptions {
  data: () => PageAnnotations
  tool: () => InkTool
  onStroke: (stroke: Stroke) => void
  onErase: (x: number, y: number, radius: number) => void
  onComment: (x: number, y: number) => void
}

interface LiveStroke {
  pointerId: number
  points: number[]
  tool: InkTool
}

/** Eraser radius as a fraction of the page width. */
const ERASER_RADIUS = 0.012

export class InkLayer {
  readonly element: HTMLDivElement
  private readonly finishedSheet: HTMLCanvasElement
  private readonly liveSheet: HTMLCanvasElement
  /** The stroke being drawn – stored only on release. */
  private live: LiveStroke | null = null
  private width = 0
  private height = 0
  private active = false

  constructor(private readonly options: InkLayerOptions) {
    this.finishedSheet = h('canvas', { class: 'pdf-ink__sheet' })
    this.liveSheet = h('canvas', { class: 'pdf-ink__sheet' })
    this.element = h('div', { class: 'pdf-ink', 'data-mode': options.tool().mode }, this.finishedSheet, this.liveSheet)

    const el = this.element
    // Newer iPads report the stylus while it hovers over the sheet. Then the
    // palm is known from the very first touch.
    el.addEventListener('pointerover', (event) => {
      if (event.pointerType === 'pen') markStylusActive()
    })
    el.addEventListener('pointerdown', this.onDown)
    el.addEventListener('pointermove', this.onMove)
    el.addEventListener('pointerup', this.onUp)
    // A cancel is not a release: the device took the touch away from the
    // stylus – usually because it took another touch as a swipe. What was
    // written until then stays.
    el.addEventListener('pointercancel', this.onUp)
  }

  setMode(mode: InkMode): void {
    this.element.dataset.mode = mode
  }

  resize(width: number, height: number): void {
    if (width === this.width && height === this.height) return
    this.width = width
    this.height = height
    this.draw()
  }

  setActive(active: boolean): void {
    if (active === this.active) return
    this.active = active
    if (active) this.draw()
    else {
      release(this.finishedSheet)
      if (!this.live) release(this.liveSheet)
    }
  }

  /**
   * Repaints the finished strokes when content or size change – and clears
   * the upper sheet: the stroke just released now lives below.
   */
  draw(): void {
    if (!this.active) return
    const strokes = this.options.data().strokes
    if (strokes.length === 0) release(this.finishedSheet)
    else {
      const context = prepare(this.finishedSheet, this.width, this.height)
      if (context) for (const stroke of strokes) paint(context, stroke, this.width, this.height, true)
    }
    if (this.live === null) release(this.liveSheet)
  }

  destroy(): void {
    release(this.finishedSheet)
    release(this.liveSheet)
    this.element.remove()
  }

  private position(event: PointerEvent, box = this.element.getBoundingClientRect()) {
    return {
      x: (event.clientX - box.left) / box.width,
      y: (event.clientY - box.top) / box.height,
      // Without a pressure sensor the browser reports 0 or 0.5 – then medium pressure applies.
      pressure: event.pressure > 0 && event.pressure !== 0.5 ? event.pressure : NO_PRESSURE,
    }
  }

  private showLive(): void {
    const stroke = this.live
    const context = prepare(this.liveSheet, this.width, this.height)
    if (!context || !stroke) return
    paint(
      context,
      {
        id: 'live',
        tool: stroke.tool.mode === 'marker' ? 'marker' : 'pen',
        color: stroke.tool.color,
        width: stroke.tool.width,
        points: stroke.points,
      },
      this.width,
      this.height,
      false,
    )
  }

  private readonly onDown = (event: PointerEvent) => {
    const tool = this.options.tool()
    if (tool.mode === 'read' || this.live) return
    // The finger scrolls, the stylus writes. That is the palm rest: on the
    // iPad the hand lies on the glass while writing, and any touch that is not
    // a stylus must leave no stroke. Only when no stylus is in play at all –
    // desktop, phone – does a non-stylus draw too.
    if (event.pointerType === 'touch' && hasStylus()) return
    // Two fingers always mean zoom, never writing.
    if (event.pointerType === 'touch' && !event.isPrimary) return
    // Only the main mouse button writes – the right one stays for the menu.
    if (event.pointerType === 'mouse' && event.button !== 0) return

    const point = this.position(event)
    if (tool.mode === 'comment') {
      event.preventDefault()
      this.options.onComment(point.x, point.y)
      return
    }
    if (event.pointerType === 'pen') markStylusActive()

    this.element.setPointerCapture(event.pointerId)
    event.preventDefault()

    if (tool.mode === 'eraser') {
      this.live = { pointerId: event.pointerId, points: [], tool }
      this.options.onErase(point.x, point.y, ERASER_RADIUS)
      return
    }
    this.live = { pointerId: event.pointerId, points: [point.x, point.y, point.pressure], tool }
    this.showLive()
  }

  private readonly onMove = (event: PointerEvent) => {
    const stroke = this.live
    if (!stroke || stroke.pointerId !== event.pointerId) return
    event.preventDefault()
    // While the stylus moves, the palm window stays open.
    if (event.pointerType === 'pen') markStylusActive()

    if (stroke.tool.mode === 'eraser') {
      const point = this.position(event)
      this.options.onErase(point.x, point.y, ERASER_RADIUS)
      return
    }

    // Take the intermediate points along: the device reports more points than
    // there are frames. Fast writers would otherwise get corners instead of arcs.
    const coalesced = typeof event.getCoalescedEvents === 'function' ? event.getCoalescedEvents() : []
    const box = this.element.getBoundingClientRect()
    for (const each of coalesced.length > 0 ? coalesced : [event]) {
      const point = this.position(each, box)
      stroke.points.push(point.x, point.y, point.pressure)
    }
    this.showLive()
  }

  private readonly onUp = (event: PointerEvent) => {
    const stroke = this.live
    if (!stroke || stroke.pointerId !== event.pointerId) return
    this.live = null
    if (stroke.tool.mode === 'eraser') return
    if (stroke.points.length < 3) {
      release(this.liveSheet)
      return
    }
    this.options.onStroke({
      id: strokeId(),
      tool: stroke.tool.mode === 'marker' ? 'marker' : 'pen',
      color: stroke.tool.color,
      width: stroke.tool.width,
      points: stroke.points,
    })
    // Even if the store rejects the stroke (e.g. no change), tidy up.
    if (this.live === null) this.draw()
  }
}
