/**
 * Reading the text of a PDF in the browser.
 *
 * Most PDFs carry their text, and pdf.js takes it out in a moment. A page with
 * next to no text but an image on it is a scan: it is left out here, and whoever
 * the admin chose reads it. Tesseract is only loaded once there is such a page.
 */
import type { PDFDocumentProxy, PDFPageProxy } from 'pdfjs-dist'
import type { TextContent } from 'pdfjs-dist/types/src/display/api'
import { url } from '../lib/urls'
import { pdfjs } from './pdfjs'

/** Below this much text a page with an image counts as a scan – a page number or stamp is not its content. */
const MIN_TEXT_LENGTH = 25
/** About 200 dpi, what Tesseract reads best; a large format stays below the width limit. */
const RENDER_SCALE = 2.8
const MAX_RENDER_WIDTH = 2600

const TESSERACT_LANGUAGES = 'deu+eng'
const LSTM_ONLY = 1

export interface ReadPage {
  page: number
  text: string
}

/** A PDF no attempt will open – as opposed to a connection that dropped. */
export function isUnreadable(error: unknown): boolean {
  const name = (error as { name?: unknown } | null)?.name
  return name === 'PasswordException' || name === 'InvalidPDFException'
}

/** The words of a page, line by line. */
export function pageText(items: TextContent['items']): string {
  return items
    .map((item) => ('str' in item ? item.str + (item.hasEOL ? '\n' : '') : ''))
    .join('')
    .replace(/[ \t]+/g, ' ')
    .replace(/ ?\n ?/g, '\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim()
}

/** Too little to be what the page is about. Whether it is a scan then depends on an image being there. */
export function hasLittleText(text: string): boolean {
  return text.replace(/\s/g, '').length < MIN_TEXT_LENGTH
}

async function hasImage(page: PDFPageProxy, imageOps: Set<number>): Promise<boolean> {
  const { fnArray } = await page.getOperatorList()
  return fnArray.some((op) => imageOps.has(op))
}

export async function openPdf(address: string): Promise<{ pdf: PDFDocumentProxy; close: () => Promise<void> }> {
  const lib = await pdfjs()
  const task = lib.getDocument({ url: address, withCredentials: true })
  return { pdf: await task.promise, close: () => task.destroy() }
}

/** Page by page through what the PDF carries; scans are skipped. */
export async function* carriedText(pdf: PDFDocumentProxy): AsyncGenerator<ReadPage> {
  const { OPS } = await pdfjs()
  const imageOps = new Set<number>([OPS.paintImageXObject, OPS.paintInlineImageXObject, OPS.paintImageMaskXObject])
  for (let number = 1; number <= pdf.numPages; number++) {
    const page = await pdf.getPage(number)
    const text = pageText((await page.getTextContent()).items)
    const scan = hasLittleText(text) && (await hasImage(page, imageOps))
    if (!scan) yield { page: number, text }
    page.cleanup()
  }
}

async function pagePicture(page: PDFPageProxy): Promise<HTMLCanvasElement> {
  const width = page.getViewport({ scale: 1 }).width
  const viewport = page.getViewport({ scale: Math.min(RENDER_SCALE, MAX_RENDER_WIDTH / width) })
  const canvas = document.createElement('canvas')
  canvas.width = Math.floor(viewport.width)
  canvas.height = Math.floor(viewport.height)
  await page.render({ canvas, viewport }).promise
  return canvas
}

/** Tesseract with everything from this server – it would otherwise fetch its files from a CDN. */
async function startTesseract(): Promise<import('tesseract.js').Worker> {
  const { createWorker } = await import('tesseract.js')
  return createWorker(TESSERACT_LANGUAGES, LSTM_ONLY, {
    workerPath: url('ocr/worker.min.js'),
    corePath: url('ocr/tesseract-core-simd-lstm.wasm.js'),
    langPath: url('ocr'),
    workerBlobURL: false,
  })
}

/** Reads scanned pages one by one. A page that will not render stays empty rather than stopping the rest. */
export async function* recognisedText(pdf: PDFDocumentProxy, pages: number[]): AsyncGenerator<ReadPage> {
  const tesseract = await startTesseract()
  try {
    for (const number of pages) {
      let text = ''
      try {
        const page = await pdf.getPage(number)
        const picture = await pagePicture(page)
        text = (await tesseract.recognize(picture)).data.text.trim()
        picture.width = 0
        page.cleanup()
      } catch {
        text = ''
      }
      yield { page: number, text }
    }
  } finally {
    await tesseract.terminate()
  }
}
