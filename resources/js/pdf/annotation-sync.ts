/**
 * The annotations of one PDF – fetched from the server, written back there.
 *
 * The rules themselves (add a stroke, erase, undo, comments) stay in
 * lib/annotations.ts and work on the familiar `AnnotationStore`. What is
 * added here is what the old sync used to do: **saving happens per page** and
 * only after a moment of quiet. Writing one sentence draws twenty strokes –
 * that must not become twenty requests but one.
 *
 * Nothing may get lost. If saving fails, the page stays "pending", the viewer
 * says so, and it is retried later. In addition every unconfirmed page lies in
 * `localStorage` (annotation-backup.ts): closing the window while the server
 * is silent is survived.
 */
import { t } from '../lib/i18n'
import { hasContent, pageKey, pageOf, type AnnotationStore, type PageAnnotations } from '../lib/annotations'
import { AnnotationBackup } from './annotation-backup'
import { fetchAnnotations, payloadOf, saveAnnotationPage } from './annotation-transport'

const IDLE_MS = 600
/** First retry after a failure – then twice as long each time. */
const FIRST_RETRY_MS = 3000
const MAX_RETRY_MS = 60_000

export type SaveState = 'saved' | 'pending' | 'error'

type Listener = (page: number) => void
type Rule = (store: AnnotationStore, noteId: string) => AnnotationStore

export class AnnotationSync {
  private store: AnnotationStore = {}
  private readonly pending = new Set<number>()
  private readonly inFlight = new Set<number>()
  private readonly timers = new Map<number, number>()
  private readonly listeners = new Set<Listener>()
  private readonly backup: AnnotationBackup
  private retryTimer: number | undefined
  private retryDelay = FIRST_RETRY_MS
  private error: string | null = null
  private destroyed = false

  constructor(
    private readonly noteId: string,
    private readonly onState: (state: SaveState, message: string | null) => void,
  ) {
    this.backup = new AnnotationBackup(noteId)
    window.addEventListener('pagehide', this.onLeave)
    document.addEventListener('visibilitychange', this.onHide)
    window.addEventListener('online', this.retryNow)
  }

  /**
   * Fetches from the server. Throws on failure – the caller decides whether
   * only reading is allowed then.
   *
   * Only afterwards comes what was still on the device: it is newer than the
   * server, otherwise it would not be there any more.
   */
  async load(signal?: AbortSignal): Promise<void> {
    const fromServer = await fetchAnnotations(this.noteId, signal)
    if (this.destroyed) return
    this.store = fromServer

    for (const [page, content] of this.backup.read()) {
      const current = this.page(page)
      // Already arrived? Then there is nothing to send on.
      if (JSON.stringify(payloadOf(current)) === JSON.stringify(payloadOf(content))) {
        this.backup.remove(page)
        continue
      }
      this.store = { ...this.store, [pageKey(this.noteId, page)]: { ...content, updatedAt: Date.now() } }
      this.pending.add(page)
      this.schedule(page)
    }
    for (const listener of this.listeners) listener(0)
  }

  page(number: number): PageAnnotations {
    return pageOf(this.store, this.noteId, number)
  }

  /** The whole store – for downloading with annotations. */
  all(): AnnotationStore {
    return this.store
  }

  hasAnything(): boolean {
    return Object.values(this.store).some(hasContent)
  }

  hasPending(): boolean {
    return this.pending.size > 0 || this.inFlight.size > 0
  }

  /** Reports every changed page; `0` means: everything is new. */
  subscribe(listener: Listener): () => void {
    this.listeners.add(listener)
    return () => this.listeners.delete(listener)
  }

  /**
   * Applies a rule from lib/annotations.ts.
   *
   * The rules return the same store when nothing changed – an eraser swiping
   * through empty space therefore triggers neither repaint nor save.
   */
  change(page: number, rule: Rule): void {
    if (this.destroyed) return
    const next = rule(this.store, this.noteId)
    if (next === this.store) return
    this.store = next
    this.pending.add(page)
    this.backup.write(page, payloadOf(this.page(page)))
    this.report()
    for (const listener of this.listeners) listener(page)
    this.schedule(page)
  }

  /** Sends everything pending at once – when closing and leaving. */
  flush(keepalive = false): void {
    for (const [page, timer] of this.timers) {
      window.clearTimeout(timer)
      this.timers.delete(page)
    }
    for (const page of this.pending) void this.save(page, keepalive)
  }

  destroy(): void {
    this.flush()
    this.destroyed = true
    this.listeners.clear()
    window.clearTimeout(this.retryTimer)
    window.removeEventListener('pagehide', this.onLeave)
    document.removeEventListener('visibilitychange', this.onHide)
    window.removeEventListener('online', this.retryNow)
  }

  private schedule(page: number): void {
    window.clearTimeout(this.timers.get(page))
    this.timers.set(
      page,
      window.setTimeout(() => {
        this.timers.delete(page)
        void this.save(page)
      }, IDLE_MS),
    )
  }

  private async save(page: number, keepalive = false): Promise<void> {
    // A running request sends the newer version afterwards when it ends.
    if (this.inFlight.has(page) || !this.pending.has(page)) return
    const payload = payloadOf(this.page(page))
    this.pending.delete(page)
    this.inFlight.add(page)
    try {
      await saveAnnotationPage(this.noteId, page, payload, keepalive)
      if (!this.pending.has(page)) this.backup.remove(page)
      this.error = null
      this.retryDelay = FIRST_RETRY_MS
      // The server is back – what failed before need not wait for the clock.
      if (this.retryTimer !== undefined) {
        window.clearTimeout(this.retryTimer)
        this.retryTimer = undefined
        queueMicrotask(() => this.flush())
      }
    } catch (error) {
      // Discard nothing: the page stays pending and is sent again later.
      this.pending.add(page)
      this.error =
        error instanceof Error && error.name !== 'TypeError' ? error.message : t('Keine Verbindung zum Server.')
      this.scheduleRetry()
    } finally {
      this.inFlight.delete(page)
      // Kept writing during the request? Then the newer version follows.
      if (this.pending.has(page) && this.error === null) {
        if (this.destroyed) void this.save(page, true)
        else this.schedule(page)
      }
      if (!this.destroyed) this.report()
    }
  }

  private scheduleRetry(): void {
    if (this.destroyed || this.retryTimer !== undefined) return
    this.retryTimer = window.setTimeout(() => {
      this.retryTimer = undefined
      this.retryDelay = Math.min(this.retryDelay * 2, MAX_RETRY_MS)
      this.flush()
    }, this.retryDelay)
  }

  private report(): void {
    const state: SaveState = this.error !== null ? 'error' : this.hasPending() ? 'pending' : 'saved'
    this.onState(state, this.error)
  }

  private readonly retryNow = () => {
    if (this.pending.size === 0) return
    window.clearTimeout(this.retryTimer)
    this.retryTimer = undefined
    this.retryDelay = FIRST_RETRY_MS
    this.flush()
  }

  private readonly onLeave = () => this.flush(true)

  private readonly onHide = () => {
    // iOS does not fire `pagehide` reliably for web apps on the home screen.
    if (document.visibilityState === 'hidden') this.flush(true)
  }
}
