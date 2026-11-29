/**
 * "Offline verfügbar" – per device.
 *
 * The server stays authoritative. Whoever marks a note or a whole folder for
 * the road gets a copy in IndexedDB, plus the images and attachments in the
 * service worker's cache. Without a connection the app then opens the
 * offline view (`/offline`), which works only with that copy.
 *
 * Marking is a device matter: on the laptop you want to take other things
 * along than on the phone.
 *
 * This module is the reactive facade Blade and the views use
 * (`$store.offline`); the work happens in `package`, `queue` and `file-cache`.
 */
import { LivewireEvent, dispatchLivewire } from '../lib/events'
import { Endpoint } from '../lib/endpoints'
import { getJson } from '../lib/http'
import { Alpine } from '../livewire'
import { claimDeviceData } from './device-data'
import { requestShellCache, syncFileCache } from './file-cache'
import { idb } from './idb'
import { fetchPackage, readPackageMeta, storePackage } from './package'
import { deliverQueue, enqueue, queuedChanges } from './queue'
import type { Mark, MarkKind, OfflineNote, OfflineScope, QueuedChange } from './types'
import { errorMessage } from '../lib/errors'
import { count, t } from '../lib/i18n'

const REFRESH_MS = 5 * 60 * 1000
/** After a save, refresh this much later – bundled, not on every keystroke. */
const SAVE_REFRESH_MS = 4000
/** With "everything" the package is large – refresh less often. */
const SAVE_REFRESH_EVERYTHING_MS = 60_000

const EVERYTHING_MARK: Omit<Mark, 'at'> = { key: 'all', kind: 'all', id: 'all', name: 'Alle Notizen' }

interface OfflineState {
  ready: boolean
  marks: Mark[]
  covered: string[]
  pending: number
  busy: boolean
  lastSync: number
  error: string | null
  showing: boolean
  bytes: number
  /** More notes than a package holds – the oldest are missing. */
  truncated: boolean
}

const state: OfflineState = Alpine.reactive<OfflineState>({
  ready: false,
  marks: [],
  covered: [],
  pending: 0,
  busy: false,
  lastSync: 0,
  error: null,
  showing: false,
  bytes: 0,
  truncated: false,
})

let refreshTimer: number | undefined
let saveTimer: number | undefined
/** `startOnline` may run more than once; the `online` listener is added only the first time. */
let listeningForOnline = false

function markKey(kind: MarkKind, id: string): string {
  return kind === 'all' ? EVERYTHING_MARK.key : `${kind}:${id}`
}

export const offline = {
  get state(): OfflineState {
    return state
  },

  get count(): number {
    return state.marks.length
  },

  get pending(): number {
    return state.pending
  },

  get showing(): boolean {
    return state.showing
  },

  get everything(): boolean {
    return state.marks.some((mark) => mark.kind === 'all')
  },

  has(kind: MarkKind, id: string): boolean {
    return state.marks.some((mark) => mark.kind === kind && mark.id === id)
  },

  /** Is this note kept offline – marked itself, via a folder, or because everything is? */
  covers(noteId: string, folderId: string | null = null): boolean {
    if (this.everything || state.covered.includes(noteId) || this.has('note', noteId)) return true
    return folderId !== null && this.has('folder', folderId)
  },

  async init(): Promise<void> {
    try {
      state.marks = (await idb.all('marks')).sort((a, b) => a.at - b.at)
      const meta = await readPackageMeta()
      state.covered = meta?.covered ?? []
      state.lastSync = meta?.lastSync ?? 0
      state.bytes = meta?.bytes ?? 0
      state.truncated = meta?.truncated ?? false
      state.pending = (await queuedChanges()).length
    } catch {
      // Private mode without IndexedDB: then there is simply no offline.
    }
    state.ready = true
  },

  /** The main view is online: deliver the queue, refresh the copy. */
  async startOnline(): Promise<void> {
    // Before anything is read or delivered: another account's data on this device goes first.
    await claimDeviceData().catch(() => undefined)
    await this.init()
    if (state.pending > 0) await this.flush()
    if (state.marks.length > 0) await this.refresh()
    window.clearInterval(refreshTimer)
    refreshTimer = window.setInterval(() => {
      if (navigator.onLine && state.marks.length > 0) void this.refresh()
    }, REFRESH_MS)
    if (listeningForOnline) return
    listeningForOnline = true
    window.addEventListener('online', () => {
      void this.flush().then(() => this.refresh())
    })
  },

  /** Refresh shortly after a change – bundled, not on every keystroke. */
  noteSaved(id: string): void {
    if (!this.covers(id)) return
    window.clearTimeout(saveTimer)
    saveTimer = window.setTimeout(
      () => void this.refresh(),
      this.everything ? SAVE_REFRESH_EVERYTHING_MS : SAVE_REFRESH_MS,
    )
  },

  async toggle(kind: MarkKind, id: string, name: string): Promise<void> {
    if (this.has(kind, id)) {
      await this.forget(markKey(kind, id))
    } else {
      const mark: Mark = {
        key: markKey(kind, id),
        kind,
        id,
        name: name || (kind === 'folder' ? t('Ordner') : t('Notiz')),
        at: Date.now(),
      }
      await idb.put('marks', mark)
      state.marks = [...state.marks, mark]
      // Show it as available at once; the copy follows.
      if (kind === 'note') state.covered = [...state.covered, id]
    }
    await this.refresh()
  },

  /**
   * Everything offline – or only what is marked again. Single marks stay:
   * whoever switches "everything" off again gets their previous selection
   * back.
   */
  async setEverything(on: boolean): Promise<void> {
    if (on === this.everything) return
    if (on) {
      const mark: Mark = { ...EVERYTHING_MARK, name: t('Alle Notizen'), at: Date.now() }
      await idb.put('marks', mark)
      state.marks = [mark, ...state.marks]
    } else {
      await this.forget(EVERYTHING_MARK.key)
    }
    await this.refresh()
  },

  async scope(): Promise<OfflineScope | null> {
    const scope = await getJson<OfflineScope>(Endpoint.offlineScope).catch(() => null)
    // A login page or captive portal answers 200 without JSON – that is no scope either.
    return typeof scope?.notes === 'number' ? scope : null
  },

  async remove(key: string): Promise<void> {
    await this.forget(key)
    await this.refresh()
  },

  async forget(key: string): Promise<void> {
    await idb.delete('marks', key)
    state.marks = state.marks.filter((mark) => mark.key !== key)
  },

  async refresh(): Promise<void> {
    if (state.busy || !navigator.onLine) return
    state.busy = true
    state.error = null
    try {
      const pack = await fetchPackage(state.marks)
      const meta = await storePackage(pack, Date.now())
      state.covered = meta.covered
      state.lastSync = meta.lastSync
      state.bytes = meta.bytes ?? 0
      state.truncated = meta.truncated ?? false
      await syncFileCache(pack.files)
      requestShellCache()
    } catch (error) {
      state.error = errorMessage(error, t('Die Abschrift ließ sich nicht holen.'))
    } finally {
      state.busy = false
    }
  },

  async flush(): Promise<void> {
    if (!navigator.onLine) return
    try {
      // Inside the try: without IndexedDB (private mode) reading the queue fails too.
      const changes = await queuedChanges()
      state.pending = changes.length
      if (changes.length === 0) return
      const { remaining, conflicts } = await deliverQueue(changes)
      state.pending = remaining
      if (conflicts > 0) {
        state.error = count(
          conflicts,
          ':count Notiz wurde inzwischen auf dem Server geändert. Die Offline-Fassung steht im Versionsverlauf.',
          ':count Notizen wurden inzwischen auf dem Server geändert. Die Offline-Fassung steht im Versionsverlauf.',
        )
      }
      dispatchLivewire(LivewireEvent.treeChanged)
    } catch (error) {
      state.error = errorMessage(error, t('Der Abgleich klappte nicht.'))
    }
  },

  /** Offline: records a change and updates the copy along with it. */
  async queue(change: QueuedChange, note: OfflineNote): Promise<void> {
    await enqueue(change, note)
    state.pending = (await queuedChanges()).length
  },

  /** Switches "everything offline" on – after saying how much space it takes. */
  async askEverything(): Promise<boolean> {
    const { confirmEverything } = await import('./manager')
    if (!(await confirmEverything())) return false
    await this.setEverything(true)
    return true
  },

  openManager(): void {
    state.showing = true
    void import('./manager').then(({ openOfflineManager }) =>
      openOfflineManager(() => {
        state.showing = false
      }),
    )
  },
}
