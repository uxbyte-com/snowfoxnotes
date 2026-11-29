/**
 * The bar above the PDF viewer: status and warning on the left; paging,
 * writing, download and zoom on the right.
 */
import { t } from '../lib/i18n'
import { h, iconElement } from '../ui/dom'
import { iconButton, StatusBadge, Warning } from './status-bar'
import { MAX_ZOOM, MIN_ZOOM } from './zoom'

export interface ViewerToolbarActions {
  previous: () => void
  next: () => void
  /** Opens the writing view; `null` hides the button (read only). */
  edit: (() => void) | null
  download: (button: HTMLButtonElement) => void
  zoomOut: () => void
  zoomIn: () => void
  /** Back to the window width. */
  resetZoom: () => void
}

export interface ViewerToolbarState {
  loaded: boolean
  page: number
  pageCount: number
  writing: boolean
  zoom: number
}

export class ViewerToolbar {
  readonly element: HTMLDivElement
  readonly status = new StatusBadge()
  readonly warning = new Warning()
  private readonly previous: HTMLButtonElement
  private readonly next: HTMLButtonElement
  private readonly edit: HTMLButtonElement | null
  private readonly download: HTMLButtonElement
  private readonly smaller: HTMLButtonElement
  private readonly larger: HTMLButtonElement
  private readonly zoomLabel: HTMLButtonElement

  /** @param hasFile false when the server does not have the file – nothing to download then. */
  constructor(
    actions: ViewerToolbarActions,
    private readonly hasFile: boolean,
  ) {
    this.status.set(t('Wird geöffnet …'))
    this.previous = iconButton('chevronLeft', t('Vorherige Seite'), actions.previous)
    this.next = iconButton('chevronRight', t('Nächste Seite'), actions.next)
    const edit = actions.edit
    this.edit = edit
      ? h(
          'button',
          { type: 'button', class: 'button pdf__edit', title: t('Schreiben, markieren, kommentieren') },
          iconElement('pen'),
          t('Bearbeiten'),
        )
      : null
    this.edit?.addEventListener('click', () => edit?.())
    this.download = iconButton('download', t('Herunterladen'), actions.download, t('Herunterladen'))
    this.smaller = iconButton('minus', t('Kleiner'), actions.zoomOut)
    this.larger = iconButton('plus', t('Größer'), actions.zoomIn)
    this.zoomLabel = h('button', { type: 'button', class: 'pdf__zoom', title: t('Auf Fensterbreite') }, '100%')
    this.zoomLabel.addEventListener('click', actions.resetZoom)

    this.element = h(
      'div',
      { class: 'pdf__bar' },
      this.status.element,
      this.warning.element,
      h('div', { class: 'pdf__spacer' }),
      this.previous,
      this.next,
      this.edit,
      this.download,
      // Phones hide these: two fingers zoom there, and the bar is too narrow for all of it.
      h(
        'span',
        { class: 'pdf__zoom-controls' },
        h('span', { class: 'tool__divider' }),
        this.smaller,
        this.zoomLabel,
        this.larger,
      ),
    )
  }

  refresh(state: ViewerToolbarState): void {
    const { loaded, page, pageCount, zoom } = state
    if (loaded) this.status.set(t(':page von :pages', { page, pages: pageCount }))
    this.previous.disabled = !loaded || page <= 1
    this.next.disabled = !loaded || page >= pageCount
    if (this.edit) this.edit.disabled = !loaded || state.writing
    this.download.disabled = !this.hasFile || this.download.querySelector('.spinner') !== null
    this.smaller.disabled = !loaded || zoom <= MIN_ZOOM
    this.larger.disabled = !loaded || zoom >= MAX_ZOOM
    this.zoomLabel.textContent = `${Math.round(zoom * 100)}%`
  }

  /** Puts the focus back on the edit button – after the writing view closed. */
  focusEdit(): void {
    this.edit?.focus({ preventScroll: true })
  }

  destroy(): void {
    this.status.destroy()
  }
}
