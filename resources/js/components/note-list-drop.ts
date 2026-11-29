/**
 * Dropping files onto the list: PDFs become documents, Markdown and text
 * files become notes – in the folder the list shows.
 *
 * Mixed into the list's Alpine component (note-list.ts); `this` is that
 * component.
 */
import { errorMessage } from '../lib/errors'
import { count, t } from '../lib/i18n'
import { isMarkdownFile, parseMarkdownFile } from '../lib/import-markdown'
import { startOcrIfPending } from '../lib/pdf-text'
import { countPdfPages, uploadFile } from '../lib/upload'
import type { NoteListThis as This } from './note-list'

const ERROR_NOTICE_MS = 4000

export interface FileDropMethods {
  hasFiles(event: DragEvent): boolean
  fileDragOver(this: This, event: DragEvent): void
  fileDragLeave(this: This, event: DragEvent): void
  fileDrop(this: This, event: DragEvent): Promise<void>
  uploadPdfs(this: This, files: File[]): Promise<void>
}

function isPdf(file: File): boolean {
  return /\.pdf$/i.test(file.name) || file.type === 'application/pdf'
}

export function noteListFileDrop(): FileDropMethods {
  return {
    hasFiles(event) {
      return Array.from(event.dataTransfer?.types ?? []).includes('Files')
    },

    fileDragOver(event) {
      if (!this.meta.creatable || !this.hasFiles(event)) return
      event.preventDefault()
      this.say(t('PDF oder Markdown hier ablegen'), 0)
    },

    fileDragLeave(event) {
      const current = event.currentTarget
      const related = event.relatedTarget
      if (current instanceof Node && !(related instanceof Node && current.contains(related))) this.say(null)
    },

    async fileDrop(event) {
      if (!this.meta.creatable || !this.hasFiles(event)) return
      event.preventDefault()
      const files = Array.from(event.dataTransfer?.files ?? [])
      const pdfs = files.filter(isPdf)
      if (pdfs.length > 0) {
        await this.uploadPdfs(pdfs)
        return
      }
      const markdown = files.filter(isMarkdownFile)
      if (markdown.length === 0) {
        this.say(t('Nur PDF-, Markdown- und Textdateien'))
        return
      }
      const parsed = await Promise.all(markdown.map(async (file) => parseMarkdownFile(await file.text(), file.name)))
      const imported = Number(await this.$wire.call('importMarkdown', parsed)) || 0
      this.say(count(imported, 'Notiz eingelesen', 'Notizen eingelesen'))
    },

    /** One after another, not all at once: every file is opened once to read its page count. */
    async uploadPdfs(files) {
      let created = 0
      for (const file of files) {
        try {
          this.say(t('„:name“ wird gelesen …', { name: file.name }), 0)
          const pages = await countPdfPages(file)
          const stored = await uploadFile(file, file.name, 'pdf', (share) =>
            this.say(
              share >= 1
                ? t('„:name“ ist angekommen', { name: file.name })
                : t('„:name“ wird übertragen … :percent %', { name: file.name, percent: Math.round(share * 100) }),
              0,
            ),
          )
          startOcrIfPending(stored)
          await this.$wire.call('createPdf', stored.id, pages)
          created += 1
        } catch (error) {
          this.say(errorMessage(error, t('Das PDF ließ sich nicht aufnehmen.')), ERROR_NOTICE_MS)
          return
        }
      }
      this.say(count(created, 'PDF aufgenommen', 'PDFs aufgenommen'))
    },
  }
}
