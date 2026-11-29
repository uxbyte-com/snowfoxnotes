/**
 * The writing mode – its own surface above everything.
 *
 * Deliberately **not** built into the viewer: while reading nothing should
 * leave a stroke, and while writing nothing should select text. Two modes in
 * one surface would mean every touch could mean either.
 *
 * That is also why **all selection is switched off** here: on the tablet a
 * long press would otherwise pull the copy menu over the page mid-sentence.
 */
import { t } from '../lib/i18n'
import type { PDFDocumentProxy } from 'pdfjs-dist'
import { addComment, commentId, undoStroke } from '../lib/annotations'
import { lockScroll } from '../lib/scroll-lock'
import { hasStylus } from '../lib/stylus'
import { h, iconElement } from '../ui/dom'
import type { AnnotationSync } from './annotation-sync'
import { AnnotationLayer } from './annotation-layer'
import { palmRejection } from './palm-rejection'
import { StatusBadge, type Warning } from './status-bar'
import { PageStage } from './page-stage'
import type { PageMetrics } from './pages'
import type { InkMode, InkTool } from './ink-layer'
import { inkTool, WritingToolbar } from './writing-toolbar'
import { ZOOM_STEP } from './zoom'

const PAGE_MARGIN = 24

export interface WritingViewOptions {
  title: string
  document: PDFDocumentProxy
  metrics: PageMetrics
  annotations: AnnotationSync
  startPage: number
  warning: Warning
  download: (button: HTMLButtonElement, status: StatusBadge) => void
  onClose: (lastPage: number) => void
}

export interface WritingView {
  refresh: (page: number) => void
  destroy: () => void
}

export function openWritingView(options: WritingViewOptions): WritingView {
  const { document: pdf, annotations } = options
  let mode: InkMode = 'pen'
  let newCommentId: string | null = null
  const cleanup: Array<() => void> = []

  const currentTool = (): InkTool => inkTool(mode)

  const done = h(
    'button',
    { type: 'button', class: 'text-button text-button--strong' },
    iconElement('check'),
    t('Fertig'),
  )
  done.addEventListener('click', () => options.onClose(stage.page))
  const status = new StatusBadge()
  const header = h(
    'header',
    { class: 'pdf-edit__header' },
    done,
    h('span', { class: 'pdf-edit__title' }, options.title),
    options.warning.element,
    status.element,
  )

  const toolbar = new WritingToolbar({
    onMode: (value) => setMode(value),
    zoomOut: () => stage.setZoom(stage.zoom / ZOOM_STEP),
    zoomIn: () => stage.setZoom(stage.zoom * ZOOM_STEP),
    undo: () => {
      const page = stage.page
      annotations.change(page, (store, noteId) => undoStroke(store, noteId, page))
    },
    download: (button) => options.download(button, status),
  })

  const scroller = h('div', { class: 'pdf-edit__scroll' })
  const surface = h(
    'div',
    {
      class: 'pdf-edit',
      role: 'dialog',
      'aria-modal': 'true',
      'aria-label': t(':title bearbeiten', { title: options.title }),
    },
    header,
    toolbar.element,
    scroller,
  )
  // No copy menu, no text selection: on the tablet "Copy / Look Up" would
  // otherwise suddenly lie over the page while writing.
  surface.addEventListener('contextmenu', (event) => {
    if (!(event.target instanceof HTMLTextAreaElement)) event.preventDefault()
  })

  // In the document before the stage measures its width – detached it would measure 0.
  document.body.append(surface)
  const stage = new PageStage({
    scroller,
    document: pdf,
    metrics: options.metrics,
    margin: PAGE_MARGIN,
    startPage: options.startPage,
    layer: (pageNumber, holder, before) =>
      new AnnotationLayer(pageNumber, holder, before, annotations, {
        tool: currentTool,
        onComment: createComment,
        newCommentId: () => newCommentId,
        onCommentClose: () => {
          newCommentId = null
        },
      }),
    onPage: () => refreshButtons(),
    onZoom: () => refreshButtons(),
  })
  cleanup.push(() => stage.destroy())
  // And the palm simply rests there without triggering anything.
  cleanup.push(palmRejection(scroller, () => mode !== 'read'))

  function setMode(value: InkMode): void {
    mode = value
    toolbar.showMode(value)
    for (const layer of stage.list.layers()) (layer as AnnotationLayer).setMode(value)
    // Whoever has a stylus scrolls with the finger; whoever has none draws with
    // it – then the surface must not slide along.
    if (value === 'read') delete scroller.dataset.finger
    else scroller.dataset.finger = hasStylus() ? 'stylus' : 'draws'
  }

  function createComment(pageNumber: number, x: number, y: number): void {
    const id = commentId()
    // Remember first, then create: the layer asks on refresh which one should open.
    newCommentId = id
    setMode('read')
    annotations.change(pageNumber, (store, noteId) => addComment(store, noteId, pageNumber, { id, x, y, text: '' }))
  }

  function refreshButtons(): void {
    status.set(t(':page von :pages', { page: stage.page, pages: pdf.numPages }))
    toolbar.refresh({ zoom: stage.zoom, canUndo: annotations.page(stage.page).strokes.length > 0 })
  }

  // Nothing behind is operable any more – not even scrollable.
  cleanup.push(lockScroll('all'))

  const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && !event.defaultPrevented) options.onClose(stage.page)
  }
  window.addEventListener('keydown', onKey)
  cleanup.push(() => window.removeEventListener('keydown', onKey))

  setMode('pen')
  refreshButtons()
  done.focus({ preventScroll: true })

  return {
    refresh(page) {
      stage.list.refresh(page)
      refreshButtons()
    },
    destroy() {
      for (const step of cleanup.reverse()) step()
      status.destroy()
      surface.remove()
    },
  }
}
