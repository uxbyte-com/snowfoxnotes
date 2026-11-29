/**
 * The viewer for a PDF document.
 *
 * Pages stand one below the other and scroll continuously – like in any PDF
 * program. Only what is nearby is drawn; the rest merely keeps its place.
 *
 * The file comes straight from the server, **in chunks** (`Range`): whoever
 * opens page 1 of a three-hundred-page script does not wait for all three
 * hundred. If it is in the offline cache, the service worker serves the same
 * chunks from there.
 *
 * The annotations live next to it, per page, on the server as well (see
 * annotation-sync.ts). Writing happens on its own surface (writing-view.ts);
 * here they are only shown.
 *
 * The viewer lives in a `wire:ignore` host: Livewire does not touch it, and
 * `destroy()` removes everything it attached.
 */
import { t } from '../lib/i18n'
import type { PDFDocumentLoadingTask, PDFDocumentProxy } from 'pdfjs-dist'
import { AppEvent, emit, listen } from '../lib/events'
import { ElementData, Selector } from '../lib/dom-contract'
import { h } from '../ui/dom'
import { AnnotationLayer } from './annotation-layer'
import { AnnotationStatus } from './annotation-status'
import { downloadWithAnnotations, openDownloadMenu, type DownloadSource } from './download'
import { Warning } from './status-bar'
import { PageStage } from './page-stage'
import type { PageMetrics } from './pages'
import { pdfjs } from './pdfjs'
import { openWritingView, type WritingView } from './writing-view'
import { ViewerToolbar } from './viewer-toolbar'
import { errorPlaceholder, loadingPlaceholder, openErrorText, writingPlaceholder } from './viewer-placeholders'
import { ZOOM_STEP } from './zoom'

export interface PdfViewerConfig {
  noteId: string
  fileId: string
  /** Address of the file – answers range requests (206). */
  url: string | null
  name: string
  /** Page count according to the server; 0 when unknown. */
  pages: number
  /** false: read only – the note is in the trash, or this is the offline view. */
  editable: boolean
  /** Offline view: annotations can neither be fetched nor saved. */
  offline?: boolean
}

/** pdf.js fetches at most this many bytes at once. */
const RANGE_CHUNK_BYTES = 65536 * 4
const PAGE_MARGIN = 32

export function mountPdfViewer(host: HTMLElement, config: PdfViewerConfig): { destroy: () => void } {
  let gone = false
  let loadTask: PDFDocumentLoadingTask | null = null
  let pdf: PDFDocumentProxy | null = null
  let stage: PageStage | null = null
  /** Page and zoom outlive the stage: writing tears it down and rebuilds it afterwards. */
  let currentPage = 1
  let zoom = 1
  let writingView: WritingView | null = null
  const metrics: PageMetrics = new Map()
  const cleanup: Array<() => void> = []

  const toolbar = new ViewerToolbar(
    {
      previous: () => stage?.jumpTo(stage.page - 1),
      next: () => stage?.jumpTo(stage.page + 1),
      edit: config.editable ? () => void openWriting() : null,
      download: (button) => openDownloadMenu(downloadSource, button, status),
      zoomOut: () => stage?.setZoom(stage.zoom / ZOOM_STEP),
      zoomIn: () => stage?.setZoom(stage.zoom * ZOOM_STEP),
      resetZoom: () => stage?.setZoom(1),
    },
    Boolean(config.url),
  )
  const { status, warning } = toolbar
  const scroller = h('div', { class: 'pdf__scroll' })
  host.replaceChildren(h('div', { class: 'pdf' }, toolbar.element, scroller))

  const refreshButtons = () =>
    toolbar.refresh({
      loaded: pdf !== null,
      page: stage?.page ?? currentPage,
      pageCount: pdf?.numPages ?? 0,
      writing: writingView !== null,
      zoom,
    })
  refreshButtons()

  const annotationStatus = new AnnotationStatus({
    noteId: config.noteId,
    offline: config.offline === true,
    warning,
    onSettled: () => refreshButtons(),
  })
  const annotations = annotationStatus.sync
  const downloadSource: DownloadSource = { url: config.url, name: config.name, noteId: config.noteId, annotations }
  cleanup.push(
    annotations.subscribe((page) => {
      stage?.list.refresh(page)
      writingView?.refresh(page)
    }),
  )
  void annotationStatus.load()

  // Jump to a page from outside – e.g. from the notes next to the PDF.
  cleanup.push(
    listen(
      AppEvent.pdfJump,
      (page) => {
        if (Number.isFinite(page) && page >= 1) stage?.jumpTo(Math.min(page, pdf?.numPages ?? page))
      },
      host,
    ),
  )

  const showLoading = (progress: string | null) => scroller.replaceChildren(loadingPlaceholder(progress))

  const showError = (text: string) => {
    status.set('')
    scroller.replaceChildren(errorPlaceholder(text, config.name))
  }

  const open = async () => {
    if (!config.url) {
      showError(t('Diese Datei liegt nicht auf dem Server.'))
      return
    }
    showLoading(null)
    try {
      const lib = await pdfjs()
      if (gone) return
      loadTask = lib.getDocument({ url: config.url, rangeChunkSize: RANGE_CHUNK_BYTES, withCredentials: true })
      loadTask.onProgress = ({ loaded, total }: { loaded: number; total: number }) => {
        // Only while nothing is visible yet – afterwards pdf.js keeps loading quietly.
        if (!pdf && !gone && total > 0 && loaded < total) {
          showLoading(t('Wird geholt … :percent %', { percent: Math.round((loaded / total) * 100) }))
        }
      }
      const opened = await loadTask.promise
      if (gone) return
      // The first page's format applies to all until they know their own.
      const first = await opened.getPage(1)
      if (gone) return
      const raw = first.getViewport({ scale: 1 })
      metrics.set(1, raw.height / raw.width)
      pdf = opened
      buildStage(1)
    } catch (error) {
      if (gone) return
      showError(openErrorText(error, config.offline === true))
    }
  }

  /** For the assistant and the notes next to the PDF: which page is visible. */
  function markPage(page: number): void {
    currentPage = page
    host.dataset[ElementData.currentPage] = String(page)
  }

  function publishPage(page: number): void {
    markPage(page)
    emit(AppEvent.pdfPageChanged, page, { target: host, bubbles: true })
  }

  function buildStage(startPage: number): void {
    if (!pdf || gone) return
    stage = new PageStage({
      scroller,
      document: pdf,
      metrics,
      margin: PAGE_MARGIN,
      startPage,
      initialZoom: zoom,
      layer: (pageNumber, holder, before) => new AnnotationLayer(pageNumber, holder, before, annotations, null),
      onPage: (page) => {
        publishPage(page)
        refreshButtons()
      },
      onZoom: (factor) => {
        zoom = factor
        refreshButtons()
      },
    })
    markPage(startPage)
    stage.list.refresh(0)
    refreshButtons()
  }

  function teardownStage(): void {
    stage?.destroy()
    stage = null
  }

  async function openWriting(): Promise<void> {
    if (!pdf || writingView || !config.editable) return
    // Without the server's annotations nothing is written: the first new line
    // would otherwise overwrite the whole page there with just this one.
    if (!(await annotationStatus.load())) {
      status.hint(t('Anmerkungen fehlen – Schreiben geht erst wieder mit Verbindung.'))
      return
    }
    if (!pdf || writingView || gone) return
    const startPage = stage?.page ?? 1
    // While writing, the view below rests: drawing the same document twice at
    // once only causes trouble.
    teardownStage()
    scroller.replaceChildren(writingPlaceholder())
    const writingWarning = new Warning()
    annotationStatus.setWritingWarning(writingWarning)
    writingView = openWritingView({
      title: noteTitle(),
      document: pdf,
      metrics,
      annotations,
      startPage,
      warning: writingWarning,
      download: (button, writingStatus) => void downloadWithAnnotations(downloadSource, button, writingStatus),
      onClose: (lastPage) => {
        writingView?.destroy()
        writingView = null
        annotationStatus.setWritingWarning(null)
        // Send what was just written at once – not only after the idle pause.
        annotations.flush()
        buildStage(lastPage)
        toolbar.focusEdit()
      },
    })
    annotationStatus.showWarning()
    refreshButtons()
  }

  /** The note title as it stands above the viewer right now – else the file name. */
  function noteTitle(): string {
    const field = host.parentElement?.querySelector<HTMLInputElement>(Selector.editorTitle)
    return field?.value.trim() || config.name
  }

  void open()

  return {
    destroy() {
      if (gone) return
      writingView?.destroy()
      writingView = null
      annotationStatus.destroy()
      gone = true
      for (const step of cleanup.reverse()) step()
      teardownStage()
      toolbar.destroy()
      void loadTask?.destroy()
      loadTask = null
      pdf = null
      host.replaceChildren()
    },
  }
}
