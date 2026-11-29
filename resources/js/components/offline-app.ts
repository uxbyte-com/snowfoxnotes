/**
 * The offline view.
 *
 * It runs without Livewire and without the server – only on the copy the
 * main view stored in IndexedDB. Writing goes into the queue; as soon as the
 * server answers again the way leads back into the full view, which delivers
 * the queue.
 */
import { Endpoint, Page } from '../lib/endpoints'
import { count, languageTag, t } from '../lib/i18n'
import { url } from '../lib/urls'
import { coveredMarkdown, markdownToPlainText } from '../lib/markdown'
import { canWrite } from '../lib/role'
import { containsFolded } from '../lib/search'
import { COMPACT_QUERY } from '../lib/viewport'
import { foldersWithNotes, type FolderRow } from '../offline/folder-tree'
import { idb } from '../offline/idb'
import { queuedChanges } from '../offline/queue'
import { offline } from '../offline/store'
import type { OfflineFolder, OfflineNote, QueuedChange } from '../offline/types'
import { installPrefs, prefs } from '../stores/prefs'
import type { AlpineThis } from '../types/alpine'
import { iconSvg } from '../ui/dom'
import { offlineEditing, type OfflineEditingMethods, type OfflineEditorHandles } from './offline-editing'

type Pane = 'list' | 'editor'

/** Opened offline does not mean it stays offline: knock regularly. */
const SERVER_CHECK_MS = 20_000
/** Give the editor a moment to hand over its last change before leaving. */
const LEAVE_DELAY_MS = 300

/** Date and time in the list – in the page language, read when shown. */
const listDate = () => new Intl.DateTimeFormat(languageTag(), { day: '2-digit', month: '2-digit', year: 'numeric' })
const time = () => new Intl.DateTimeFormat(languageTag(), { hour: '2-digit', minute: '2-digit' })

interface OfflineAppState {
  compact: boolean
  drawer: boolean
  pane: Pane
  online: boolean
  notes: OfflineNote[]
  folderList: OfflineFolder[]
  /** The selected folder; `null` = all offline notes. */
  folder: string | null
  search: string
  current: OfflineNote | null
  /** Ids of notes with unsent changes. */
  queued: string[]
  pending: number
  words: number
  banner: string | null
  readonly folders: FolderRow[]
}

interface OfflineAppRefs extends Record<string, HTMLElement> {
  title: HTMLInputElement
  bars: HTMLElement
  content: HTMLElement
  scroller: HTMLElement
  pdf: HTMLElement
}

interface OfflineAppMethods extends OfflineEditingMethods {
  init(this: This): Promise<void>
  load(this: This): Promise<void>
  showQueue(this: This, queue: QueuedChange[]): void
  chooseFolder(this: This, id: string | null): void
  folderName(this: This): string
  visible(this: This): OfflineNote[]
  displayTitle(note: OfflineNote): string
  preview(note: OfflineNote): string
  date(value: number): string
  icon(name: string): string
  /** App name chosen for this device – the brand at the top, as in the full view. */
  brandName(): string
  paneState(this: This, name: Pane): 'prev' | 'ahead' | null
  canWrite(): boolean
  checkServer(this: This): Promise<void>
  backOnline(): void
}

export type OfflineAppThis = AlpineThis<OfflineAppState & OfflineAppMethods, OfflineAppRefs>
type This = OfflineAppThis

export function offlineApp(): OfflineAppState & OfflineAppMethods {
  const handles: OfflineEditorHandles = { mounted: null, pdfViewer: null, titleTimer: undefined }

  return {
    compact: window.matchMedia(COMPACT_QUERY).matches,
    drawer: false,
    pane: 'list',
    online: navigator.onLine,
    notes: [],
    folderList: [],
    folder: null,
    search: '',
    current: null,
    queued: [],
    pending: 0,
    words: 0,
    banner: null,

    get folders(): FolderRow[] {
      return foldersWithNotes(this.folderList, this.notes)
    },

    async init() {
      installPrefs()
      window.matchMedia(COMPACT_QUERY).addEventListener('change', (event) => (this.compact = event.matches))
      window.addEventListener('online', () => {
        this.online = true
        void this.checkServer()
      })
      window.addEventListener('offline', () => (this.online = false))
      await offline.init()
      await this.load()
      window.setInterval(() => void this.checkServer(), SERVER_CHECK_MS)
    },

    async load() {
      this.notes = (await idb.all('notes')).sort((a, b) => b.updatedAt - a.updatedAt)
      this.folderList = await idb.all('folders')
      this.showQueue(await queuedChanges())
    },

    showQueue(queue) {
      this.queued = queue.map((change) => change.id)
      this.pending = queue.length
    },

    chooseFolder(id) {
      this.folder = id
      this.drawer = false
      this.pane = 'list'
    },

    folderName() {
      if (this.folder === null) return t('Alle offline')
      return this.folderList.find((folder) => folder.id === this.folder)?.name ?? t('Ordner')
    },

    visible() {
      return this.notes.filter(
        (note) =>
          (this.folder === null || note.folderId === this.folder) &&
          containsFolded(`${note.title} ${note.markdown} ${note.tags.join(' ')}`, this.search),
      )
    },

    displayTitle(note) {
      return (
        note.title.trim() ||
        markdownToPlainText(coveredMarkdown(note.markdown), 40) ||
        (note.pdf ? 'PDF' : t('Neue Notiz'))
      )
    },

    preview(note) {
      if (note.pdf) return count(note.pdf.pages, 'Seite', 'Seiten')
      return markdownToPlainText(coveredMarkdown(note.markdown), 90) || t('Keine weiteren Inhalte')
    },

    date(value) {
      const day = new Date(value)
      return day.toDateString() === new Date().toDateString() ? time().format(day) : listDate().format(day)
    },

    icon(name) {
      return iconSvg(name)
    },

    brandName() {
      return prefs.appName
    },

    paneState(name) {
      if (!this.compact || name === this.pane) return null
      return name === 'list' ? 'prev' : 'ahead'
    },

    ...offlineEditing(handles),

    canWrite() {
      return canWrite()
    },

    async checkServer() {
      try {
        const response = await fetch(url(Endpoint.health), { cache: 'no-store' })
        this.online = response.ok
      } catch {
        this.online = false
      }
    },

    /** The full view takes over: it delivers the queue. */
    backOnline() {
      handles.mounted?.flush()
      window.setTimeout(() => window.location.assign(url(Page.home)), LEAVE_DELAY_MS)
    },
  }
}
