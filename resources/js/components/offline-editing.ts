/**
 * Editing in the offline view: opening a note (or a PDF) from the copy,
 * remembering what was written in the queue, creating notes.
 *
 * Mixed into the offline view's Alpine component (offline-app.ts); `this` is
 * that component.
 */
import { mountEditor, type MountedEditor } from '../editor/note-editor'
import { t } from '../lib/i18n'
import { createId } from '../lib/id'
import { canWrite } from '../lib/role'
import { containsFolded } from '../lib/search'
import { fileUrl } from '../lib/urls'
import { queuedChanges } from '../offline/queue'
import { idb } from '../offline/idb'
import { offline } from '../offline/store'
import type { OfflineFolder, OfflineNote } from '../offline/types'
import type { OfflineAppThis as This } from './offline-app'

const TITLE_SAVE_DELAY_MS = 400
const LINK_TARGET_LIMIT = 30

/** Runtime handles that must not become reactive Alpine state – shared with the component. */
export interface OfflineEditorHandles {
  mounted: MountedEditor | null
  pdfViewer: { destroy: () => void } | null
  titleTimer: number | undefined
}

export interface OfflineEditingMethods {
  open(this: This, id: string): Promise<void>
  mountNoteEditor(this: This, note: OfflineNote): void
  titleChanged(this: This, value: string): void
  remember(this: This, id: string, patch: { title?: string; markdown?: string }): Promise<void>
  createNote(this: This): Promise<void>
}

function newOfflineNote(folder: OfflineFolder | undefined): OfflineNote {
  const now = Date.now()
  return {
    id: createId('nt_'),
    title: '',
    markdown: '',
    tags: [],
    folderId: folder?.id ?? null,
    folderPath: folder?.name ?? '',
    author: '',
    pinned: false,
    // 0 means: created offline, the server does not have it yet.
    revision: 0,
    createdAt: now,
    updatedAt: now,
    files: {},
    pdf: null,
  }
}

export function offlineEditing(handles: OfflineEditorHandles): OfflineEditingMethods {
  return {
    async open(id) {
      handles.mounted?.destroy()
      handles.mounted = null
      handles.pdfViewer?.destroy()
      handles.pdfViewer = null
      this.banner = null
      const note = this.notes.find((entry) => entry.id === id) ?? null
      this.current = note
      this.pane = 'editor'
      if (!note) return
      await this.$nextTick()
      if (!note.pdf) {
        this.mountNoteEditor(note)
        return
      }
      const { mountPdfViewer } = await import('../pdf/viewer')
      handles.pdfViewer = mountPdfViewer(this.$refs.pdf, {
        noteId: note.id,
        fileId: note.pdf.fileId,
        url: fileUrl(note.pdf.fileId),
        name: note.pdf.name,
        pages: note.pdf.pages,
        editable: false,
        offline: true,
      })
    },

    mountNoteEditor(note) {
      this.$refs.title.value = note.title
      this.$refs.bars.replaceChildren()
      this.$refs.content.replaceChildren()
      handles.mounted = mountEditor({
        // Readers only read, offline too.
        payload: {
          id: note.id,
          markdown: note.markdown,
          missing: [],
          files: note.files,
          revision: note.revision,
          editable: canWrite(),
        },
        content: this.$refs.content,
        bars: this.$refs.bars,
        scroller: this.$refs.scroller,
        people: [],
        onWords: (count) => (this.words = count),
        onBanner: (text) => (this.banner = text),
        host: {
          offline: true,
          save: async (markdown) => {
            await this.remember(note.id, { markdown })
            return { revision: note.revision, conflict: false }
          },
          onSaved: () => offline.noteSaved(note.id),
          linkTargets: (query) =>
            Promise.resolve(
              this.notes
                .filter((entry) => entry.id !== note.id && containsFolded(entry.title, query))
                .slice(0, LINK_TARGET_LIMIT)
                .map((entry) => ({ id: entry.id, title: this.displayTitle(entry), path: entry.folderPath })),
            ),
          mention: () => Promise.resolve(false),
          withdrawMention: () => Promise.resolve(),
          openNote: (target) => {
            if (this.notes.some((entry) => entry.id === target)) void this.open(target)
            else this.banner = t('Diese Notiz liegt nicht offline bereit.')
          },
        },
      })
    },

    titleChanged(value) {
      const note = this.current
      if (!note) return
      window.clearTimeout(handles.titleTimer)
      handles.titleTimer = window.setTimeout(() => void this.remember(note.id, { title: value }), TITLE_SAVE_DELAY_MS)
    },

    /** Remembers what was written offline – as the copy and in the queue. */
    async remember(id, patch) {
      const stored = this.notes.find((entry) => entry.id === id)
      if (!stored) return
      const existing = await idb.get('queue', id)
      const merged: OfflineNote = { ...stored, ...patch, updatedAt: Date.now() }
      await offline.queue(
        {
          id,
          // The revision offline writing started from – not the latest.
          base: existing?.base ?? stored.revision,
          title: merged.title,
          markdown: merged.markdown,
          tags: merged.tags,
          folderId: merged.folderId,
          created: existing?.created ?? stored.revision === 0,
          changedAt: Date.now(),
        },
        merged,
      )
      this.notes = this.notes.map((entry) => (entry.id === id ? merged : entry))
      if (this.current?.id === id) this.current = merged
      this.showQueue(await queuedChanges())
    },

    async createNote() {
      if (!canWrite()) return
      const note = newOfflineNote(this.folderList.find((entry) => entry.id === this.folder))
      await offline.queue(
        {
          id: note.id,
          base: 0,
          title: '',
          markdown: '',
          tags: [],
          folderId: note.folderId,
          created: true,
          changedAt: note.createdAt,
        },
        note,
      )
      await this.load()
      await this.open(note.id)
      this.$refs.title.focus()
    },
  }
}
