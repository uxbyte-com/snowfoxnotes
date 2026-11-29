/**
 * Drives the reading of PDFs.
 *
 * Nothing runs in the background on shared webspace. While PDFs wait, the
 * browser asks the server step by step. An answer either carries a file for this
 * browser to read (pdf/reading.ts), or means the server did a piece of the work
 * itself. Only one tab pumps at a time.
 */
import { Endpoint } from './endpoints'
import { AppEvent, LivewireEvent, dispatchLivewire, emit, type PdfTextProgress } from './events'
import { postJson } from './http'
import { sleep } from './async'
import { HtmlData } from './dom-contract'
import { t } from './i18n'
import type { UploadedFile } from './upload'

const MAX_ROUNDS = 400
const BUSY_WAIT_MS = 8000
/** Coordination key between tabs – not persisted, safe to rename. */
const LOCK_NAME = 'notes-ocr'
/** Stays below `notes.ocr.pages_per_request`, and well below the 8 MB shared webspace often allows. */
const PAGES_PER_REQUEST = 20
const BYTES_PER_REQUEST = 512 * 1024

interface PageText {
  page: number
  text: string
}

let running: Promise<void> | null = null

export function pumpPdfText(): Promise<void> {
  running ??= run().finally(() => (running = null))
  return running
}

/** After an upload: a PDF waiting for its text starts the pump. */
export function startOcrIfPending(file: UploadedFile): void {
  if (file.textPending) void pumpPdfText()
}

async function run(): Promise<void> {
  if (navigator.locks) {
    await navigator.locks.request(LOCK_NAME, { ifAvailable: true }, async (lock) => {
      if (lock) await work()
    })
  } else {
    await work()
  }
}

/** Scans take minutes of processor and memory – a phone leaves them to a computer. */
function canRecognise(): boolean {
  return window.matchMedia('(pointer: fine)').matches
}

/**
 * Hands pages in, a few at a time.
 *
 * @returns whether the server considers the file done
 */
export async function sendPages(
  pages: AsyncIterable<PageText>,
  total: () => number | null,
  send: (body: Record<string, unknown>) => Promise<{ finished: boolean }>,
): Promise<boolean> {
  let batch: PageText[] = []
  let bytes = 0
  for await (const page of pages) {
    batch.push(page)
    bytes += page.text.length * 2
    if (batch.length >= PAGES_PER_REQUEST || bytes >= BYTES_PER_REQUEST) {
      await send({ pages: batch })
      batch = []
      bytes = 0
    }
  }
  const { finished } = await send({ pages: batch, total: total(), last: true })
  return finished
}

async function readFile(job: NonNullable<PdfTextProgress['local']>): Promise<void> {
  const { carriedText, isUnreadable, openPdf, recognisedText } = await import('../pdf/reading')
  const send = (body: Record<string, unknown>): Promise<{ finished: boolean }> =>
    postJson(Endpoint.ocrPages(job.id), body)

  let opened: Awaited<ReturnType<typeof openPdf>>
  try {
    opened = await openPdf(job.url)
  } catch (error) {
    if (isUnreadable(error)) {
      await send({ pages: [], unreadable: true })
      return
    }
    throw error
  }
  try {
    const { pdf } = opened
    const firstStage = job.scan.length === 0
    const pages = firstStage ? carriedText(pdf) : recognisedText(pdf, job.scan)
    const finished = await sendPages(pages, () => (firstStage ? pdf.numPages : null), send)
    dispatchLivewire(LivewireEvent.pdfTextChanged, { files: finished ? [job.id] : [] })
  } finally {
    await opened.close()
  }
}

async function work(): Promise<void> {
  for (let round = 0; round < MAX_ROUNDS; round++) {
    let result: PdfTextProgress
    try {
      result = await postJson<PdfTextProgress>(Endpoint.ocrStep, { recognises: canRecognise() })
    } catch {
      return
    }
    emit(AppEvent.pdfText, result)
    if (result.finished.length > 0 || result.error) {
      dispatchLivewire(LivewireEvent.pdfTextChanged, { files: result.finished })
    }
    if (result.local) {
      try {
        await readFile(result.local)
      } catch {
        // The connection, or Tesseract would not start. The file keeps waiting for the next visit.
        emit(AppEvent.pdfText, { ...result, error: t('Das PDF ließ sich gerade nicht lesen.') })
        return
      }
      continue
    }
    if (result.error || !result.more) return
    // Another tab is working – wait a little.
    if (result.busy) await sleep(BUSY_WAIT_MS)
  }
}

/** On page load: the server renders whether PDFs wait onto the document. */
export function pumpIfWaiting(): void {
  if (Number(document.documentElement.dataset[HtmlData.pdfText] ?? 0) > 0) void pumpPdfText()
}
