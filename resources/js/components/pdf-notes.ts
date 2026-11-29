/**
 * The panel next to a PDF: jot down thoughts, open the notes about it, jump
 * to pages. On the desktop it stays open if it was left open; on the phone it
 * lies as a sheet over the PDF and starts closed.
 */
import { prefs } from '../stores/prefs'
import { isCompact } from '../lib/viewport'
import { AppEvent, emit } from '../lib/events'
import { t } from '../lib/i18n'
import { ElementData, Selector } from '../lib/dom-contract'
import { openLinkDialog, type LinkTarget } from '../editor/dialogs/link-dialog'
import type { AlpineThis } from '../types/alpine'

interface PdfNotesState {
  open: boolean
  draft: string
  /** The visible page – the viewer reports it with `pdf-page-changed`. */
  current: number
  sending: boolean
}

interface PdfNotesRefs extends Record<string, HTMLElement> {
  draft: HTMLTextAreaElement
}

type This = AlpineThis<PdfNotesState & PdfNotesMethods, PdfNotesRefs>

interface PdfNotesMethods {
  init(this: This): void
  toggle(this: This): void
  host(this: This): HTMLElement | null
  page(this: This): number
  jump(this: This, page: number): void
  remark(this: This): Promise<void>
  link(this: This): Promise<void>
}

export function pdfNotes(): PdfNotesState & PdfNotesMethods {
  return {
    open: false,
    draft: '',
    current: 1,
    sending: false,

    init() {
      this.open = !isCompact() && prefs.pdfNotes
    },

    toggle() {
      this.open = !this.open
      if (!isCompact()) prefs.set('pdfNotes', this.open)
      if (this.open) void this.$nextTick(() => this.$refs.draft?.focus())
    },

    host() {
      return this.$root.querySelector<HTMLElement>(Selector.pdfHost)
    },

    page() {
      return this.current || Number(this.host()?.dataset[ElementData.currentPage]) || 1
    },

    jump(page) {
      const host = this.host()
      if (host) emit(AppEvent.pdfJump, page, { target: host })
      if (isCompact()) this.open = false
    },

    async remark() {
      const text = this.draft.trim()
      if (!text || this.sending) return
      this.sending = true
      try {
        await this.$wire.call('addPdfRemark', text, this.page())
        this.draft = ''
      } finally {
        this.sending = false
      }
    },

    async link() {
      const target = await openLinkDialog((query) => this.$wire.call('linkTargets', query) as Promise<LinkTarget[]>, {
        title: t('Notiz verknüpfen'),
        text: t('Die Notiz bekommt einen Verweis auf dieses PDF – mit der Seite, die gerade offen ist.'),
      })
      if (target) await this.$wire.call('linkPdfNote', target.id, this.page())
    },
  }
}
