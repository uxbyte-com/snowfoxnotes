/**
 * Alpine wrapper around the PDF viewer. pdf.js is large, so the viewer module
 * is loaded only once a PDF is actually open.
 */
import { t } from '../lib/i18n'
import type { AlpineThis } from '../types/alpine'
import type { PdfViewerConfig } from '../pdf/viewer'
import { h, iconElement } from '../ui/dom'

interface PdfViewerState {
  handle: { destroy(): void } | null
  destroyed: boolean
  init(this: AlpineThis<PdfViewerState>): void
  destroy(this: AlpineThis<PdfViewerState>): void
}

export function pdfViewer(config: PdfViewerConfig): PdfViewerState {
  return {
    handle: null,
    destroyed: false,
    init() {
      import('../pdf/viewer')
        .then(({ mountPdfViewer }) => {
          // Gone again before pdf.js arrived (quick note switch)? Then do not build it at all.
          if (this.destroyed) return
          this.handle = mountPdfViewer(this.$el, config)
        })
        // The viewer chunk itself failed (offline, or replaced by an FTP update).
        .catch(() => {
          if (this.destroyed) return
          this.$el.replaceChildren(
            h(
              'div',
              { class: 'empty-state' },
              iconElement('info', 'empty-state__icon'),
              h('p', { class: 'empty-state__title' }, t('Das PDF ließ sich nicht öffnen.')),
              h('p', { class: 'empty-state__text' }, config.name),
            ),
          )
        })
    },
    destroy() {
      this.destroyed = true
      this.handle?.destroy()
    },
  }
}
