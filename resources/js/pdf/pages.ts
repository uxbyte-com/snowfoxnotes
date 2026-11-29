/**
 * The pages of the document, one below the other.
 *
 * A page is drawn only when it comes into view and discarded again when it is
 * far away: a two-hundred-page script would otherwise hold two hundred images
 * in memory, each several megabytes.
 *
 * The height is known beforehand – it comes from the page metrics. Only then
 * does the scrollbar keep its length instead of jumping on every render. While
 * a page does not know its metrics yet, the first page's apply: most documents
 * have one format throughout, and the rest arrive quietly in the background.
 * Which page is in view is computed from the viewport by visibility.ts; the
 * page itself does not need to report.
 */
import type { PDFDocumentProxy } from 'pdfjs-dist'
import { h } from '../ui/dom'
import { cancelRender, renderPage } from './render'

/** This many pages before and after the visible one are drawn ahead. */
const RENDER_BUFFER = 2

/** A4 portrait – the ratio assumed until the first page reports its own. */
const DEFAULT_RATIO = 1.414

/** What lies on top of a page – ink and comments. */
export interface PageLayer {
  resize(width: number, height: number): void
  setActive(active: boolean): void
  refresh(): void
  destroy(): void
}

export type LayerFactory = (pageNumber: number, holder: HTMLElement, before: Node) => PageLayer

/** Height per width, per page – shared between viewer and writing view. */
export type PageMetrics = Map<number, number>

class PdfPage {
  readonly element: HTMLDivElement
  private readonly canvas: HTMLCanvasElement
  private readonly numberLabel: HTMLSpanElement
  readonly layer: PageLayer | null
  private width = 0
  private active = false
  /** At which width the canvas image was drawn – 0 means none. */
  private drawnAt = 0
  /** Counts render tasks – a late result that is no longer the newest does not count. */
  private task = 0

  constructor(
    private readonly document: PDFDocumentProxy,
    readonly number: number,
    private readonly metrics: PageMetrics,
    private defaultRatio: number,
    layer?: LayerFactory,
  ) {
    this.canvas = h('canvas', { class: 'pdf-page__canvas' })
    this.numberLabel = h('span', { class: 'pdf-page__number' }, String(number))
    this.element = h('div', { class: 'pdf-page', 'data-page': number }, this.canvas, this.numberLabel)
    this.layer = layer ? layer(number, this.element, this.numberLabel) : null
  }

  get height(): number {
    return Math.round(this.width * (this.metrics.get(this.number) ?? this.defaultRatio))
  }

  setWidth(width: number): void {
    if (width === this.width) return
    this.width = width
    this.arrange()
    if (this.active && width !== this.drawnAt) void this.draw()
  }

  /** The real metrics arrived – or the first page's format is newly known. */
  metricsChanged(defaultRatio: number): void {
    this.defaultRatio = defaultRatio
    this.arrange()
  }

  setActive(active: boolean): void {
    if (active === this.active) {
      if (active && this.drawnAt !== this.width) void this.draw()
      return
    }
    this.active = active
    this.layer?.setActive(active)
    if (active) {
      void this.draw()
      return
    }
    // Far away: free memory, keep the space.
    this.task += 1
    this.clear()
  }

  destroy(): void {
    this.task += 1
    this.layer?.destroy()
    this.clear()
    this.element.remove()
  }

  private arrange(): void {
    const height = this.height
    this.element.style.width = `${this.width}px`
    this.element.style.height = `${height}px`
    this.layer?.resize(this.width, height)
  }

  private clear(): void {
    cancelRender(this.canvas)
    this.canvas.width = 0
    this.canvas.height = 0
    this.drawnAt = 0
    this.numberLabel.hidden = false
  }

  private async draw(): Promise<void> {
    if (this.width <= 0) return
    const task = ++this.task
    const width = this.width
    try {
      const page = await this.document.getPage(this.number)
      if (!this.metrics.has(this.number)) {
        const raw = page.getViewport({ scale: 1 })
        this.metrics.set(this.number, raw.height / raw.width)
        this.arrange()
      }
      if (task !== this.task) return
      const drawn = await renderPage(page, this.canvas, width)
      if (task !== this.task) {
        // Torn down meanwhile? Then the late image must not occupy memory.
        if (!this.active) this.clear()
        return
      }
      if (drawn) {
        this.drawnAt = width
        this.numberLabel.hidden = true
      }
    } catch {
      // Document closed or page broken – the number stays visible.
    }
  }
}

export class PageList {
  readonly element: HTMLDivElement
  private readonly pages: PdfPage[] = []
  private width = 0
  private current = 1
  private destroyed = false

  constructor(
    private readonly document: PDFDocumentProxy,
    private readonly metrics: PageMetrics,
    layer?: LayerFactory,
  ) {
    this.element = h('div', { class: 'pdf__pages' })
    const defaultRatio = metrics.get(1) ?? DEFAULT_RATIO
    for (let number = 1; number <= document.numPages; number++) {
      const page = new PdfPage(document, number, metrics, defaultRatio, layer)
      this.pages.push(page)
      this.element.append(page.element)
    }
    void this.fetchMetrics()
  }

  setWidth(width: number): void {
    this.width = width
    this.element.style.width = `${width}px`
    for (const page of this.pages) page.setWidth(width)
    this.setPage(this.current)
  }

  /** Draws what lies near the visible page. */
  setPage(current: number): void {
    this.current = current
    for (const page of this.pages) {
      page.setActive(this.width > 0 && Math.abs(page.number - current) <= RENDER_BUFFER)
    }
  }

  /** Repaints the layer of one page – or of all, with `0`. */
  refresh(pageNumber: number): void {
    if (pageNumber === 0) for (const page of this.pages) page.layer?.refresh()
    else this.pages[pageNumber - 1]?.layer?.refresh()
  }

  layers(): PageLayer[] {
    return this.pages.flatMap((page) => (page.layer ? [page.layer] : []))
  }

  destroy(): void {
    this.destroyed = true
    for (const page of this.pages) page.destroy()
    this.pages.length = 0
    this.element.remove()
  }

  /**
   * Fetches the metrics of all pages one after another, so drawing the
   * visible page does not wait behind two hundred requests.
   */
  private async fetchMetrics(): Promise<void> {
    for (let number = 1; number <= this.pages.length; number++) {
      if (this.destroyed) return
      if (this.metrics.has(number)) continue
      try {
        const page = await this.document.getPage(number)
        const raw = page.getViewport({ scale: 1 })
        this.metrics.set(number, raw.height / raw.width)
      } catch {
        return
      }
      if (this.destroyed) return
      const firstRatio = this.metrics.get(1) ?? DEFAULT_RATIO
      if (number === 1) for (const page of this.pages) page.metricsChanged(firstRatio)
      else this.pages[number - 1]?.metricsChanged(firstRatio)
    }
  }
}
