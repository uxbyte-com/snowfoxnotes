/**
 * Draws a PDF page into a canvas.
 *
 * A canvas can take only one drawing at a time. When the surface gets wider –
 * and that happens right when opening, as soon as the real width is measured
 * – the first task is still running. pdf.js first fills the canvas white and
 * then draws in its old, smaller size: the page ended up tiny in the top left
 * corner. So a running task is cancelled before the next one starts.
 */
import type { PDFPageProxy, RenderTask } from 'pdfjs-dist'
import { canvasDensity } from '../lib/ink'

const running = new WeakMap<HTMLCanvasElement, RenderTask>()

/**
 * Renders a page into a canvas.
 *
 * The resolution follows the screen: on a device with double pixel density it
 * draws twice as large, otherwise text looks blurry.
 *
 * Returns whether drawing really happened – a cancelled task is not an error,
 * just an outdated size.
 */
export async function renderPage(
  page: PDFPageProxy,
  canvas: HTMLCanvasElement,
  width: number,
  maxScale = 3,
): Promise<boolean> {
  const previous = running.get(canvas)
  if (previous) {
    previous.cancel()
    // Only once the old task has really given up is the canvas free.
    await previous.promise.catch(() => undefined)
  }

  const raw = page.getViewport({ scale: 1 })
  const scale = Math.min(width / raw.width, maxScale)
  const density = canvasDensity()
  const viewport = page.getViewport({ scale: scale * density })

  canvas.width = Math.floor(viewport.width)
  canvas.height = Math.floor(viewport.height)
  // The displayed size deliberately lives in the stylesheet (100 % of the
  // sheet), not here: when zooming the sheet gets its new size at once and the
  // old image grows along until the new one is rendered.

  const context = canvas.getContext('2d')
  if (!context) return false

  const task = page.render({ canvas, canvasContext: context, viewport })
  running.set(canvas, task)
  try {
    await task.promise
    return true
  } catch {
    // Cancelled (or the canvas is long gone) – the next round draws.
    return false
  } finally {
    if (running.get(canvas) === task) running.delete(canvas)
  }
}

/** Gives up a running task – when tearing down the page. */
export function cancelRender(canvas: HTMLCanvasElement): void {
  running.get(canvas)?.cancel()
  running.delete(canvas)
}
