/**
 * The scrolling stage that viewer and writing view share: the page list
 * inside a stretchable spacer, pinch-to-zoom, the "which page is visible"
 * observer, width measuring and the first jump to a start page.
 *
 * Both surfaces used to wire this up separately; now the only differences are
 * the margin around the pages and what happens when the page or zoom changes.
 */
import type { PDFDocumentProxy } from 'pdfjs-dist'
import { h } from '../ui/dom'
import { PageList, type LayerFactory, type PageMetrics } from './pages'
import { jumpToPage, observePage, type PageObserver } from './visibility'
import { clampZoom, PinchZoom } from './zoom'

/** Pages are never narrower than this, however small the window. */
const MIN_PAGE_WIDTH = 240

export interface PageStageOptions {
  scroller: HTMLElement
  document: PDFDocumentProxy
  metrics: PageMetrics
  layer: LayerFactory
  margin: number
  startPage: number
  initialZoom?: number
  /** The visible page changed. Not fired for the start page – read `page` after construction. */
  onPage: (page: number) => void
  onZoom: (zoom: number) => void
}

export class PageStage {
  readonly list: PageList
  /** Spacer between scroller and pages – holds the room stretched pages need mid-gesture. */
  readonly magnifier: HTMLDivElement
  private readonly pinch: PinchZoom
  private readonly observer: PageObserver
  private readonly cleanup: Array<() => void> = []
  private zoomFactor: number
  private currentPage: number
  private viewportWidth = 0
  private jumped = false

  constructor(private readonly options: PageStageOptions) {
    this.zoomFactor = options.initialZoom ?? 1
    this.currentPage = options.startPage
    this.list = new PageList(options.document, options.metrics, options.layer)
    this.magnifier = h('div', { class: 'pdf__magnifier' }, this.list.element)
    options.scroller.replaceChildren(this.magnifier)

    // Two fingers zoom and pan – while reading as well.
    this.pinch = new PinchZoom(
      options.scroller,
      this.magnifier,
      this.list.element,
      () => this.zoomFactor,
      (zoom) => this.setZoom(zoom),
    )
    this.observer = observePage(options.scroller, (page) => {
      this.currentPage = page
      this.list.setPage(page)
      options.onPage(page)
    })

    this.list.setPage(options.startPage)
    this.measure()
    // Track the viewport width: it decides how large the pages become.
    // `ResizeObserver` is not available everywhere; without it the window suffices.
    if (typeof ResizeObserver === 'undefined') {
      const onResize = () => this.measure()
      window.addEventListener('resize', onResize)
      this.cleanup.push(() => window.removeEventListener('resize', onResize))
    } else {
      const sizes = new ResizeObserver(() => this.measure())
      sizes.observe(options.scroller)
      this.cleanup.push(() => sizes.disconnect())
    }
  }

  get zoom(): number {
    return this.zoomFactor
  }

  get page(): number {
    return this.currentPage
  }

  setZoom(zoom: number): void {
    this.zoomFactor = clampZoom(zoom)
    this.list.setWidth(this.pageWidth())
    this.pinch.afterZoom()
    this.options.onZoom(this.zoomFactor)
    this.observer.compute()
  }

  jumpTo(page: number): void {
    const target = this.options.scroller.querySelector(`[data-page="${page}"]`)
    target?.scrollIntoView?.({ block: 'start', behavior: 'smooth' })
  }

  destroy(): void {
    for (const step of this.cleanup.reverse()) step()
    this.observer.stop()
    this.pinch.destroy()
    this.list.destroy()
    this.magnifier.remove()
  }

  private pageWidth(): number {
    return Math.round(Math.max(MIN_PAGE_WIDTH, this.viewportWidth - this.options.margin) * this.zoomFactor)
  }

  /**
   * Measures before the first frame, not after: otherwise the page draws once
   * at the emergency width and right after that properly.
   */
  private measure(): void {
    const width = this.options.scroller.clientWidth
    if (width === this.viewportWidth && this.jumped) return
    this.viewportWidth = width
    if (width > 0) this.list.setWidth(this.pageWidth())
    if (!this.jumped && width > 0) {
      // Continue where the user was – also while page heights are still settling.
      this.jumped = true
      this.cleanup.push(jumpToPage(this.options.scroller, this.options.startPage))
    }
    this.observer.compute()
  }
}
