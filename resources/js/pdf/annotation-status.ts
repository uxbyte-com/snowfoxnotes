/**
 * Whether the annotations of the open PDF are here and saved – and the
 * warning that says so in the viewer's bar (and in the writing view's, while
 * it is open).
 *
 * Writing starts only once the annotations are loaded: without the server's
 * state the first new line would overwrite the whole page there.
 */
import { t } from '../lib/i18n'
import { AnnotationSync, type SaveState } from './annotation-sync'
import type { Warning } from './status-bar'

/** How long the offline view waits for the annotations before doing without. */
const OFFLINE_PATIENCE_MS = 6000

type Availability = 'loading' | 'loaded' | 'missing'

export interface AnnotationStatusOptions {
  noteId: string
  /** Offline view: annotations can neither be fetched nor saved. */
  offline: boolean
  warning: Warning
  /** A load attempt finished (successfully or not) – the buttons may change. */
  onSettled: () => void
}

export class AnnotationStatus {
  readonly sync: AnnotationSync
  private availability: Availability = 'loading'
  private saveState: SaveState = 'saved'
  private saveMessage: string | null = null
  private loading: Promise<boolean> | null = null
  /** The writing view's warning – the same message where the eye currently is. */
  private writingWarning: Warning | null = null
  private readonly aborts: AbortController[] = []
  private destroyed = false

  constructor(private readonly options: AnnotationStatusOptions) {
    this.sync = new AnnotationSync(options.noteId, (state, message) => {
      this.saveState = state
      this.saveMessage = message
      this.showWarning()
    })
    window.addEventListener('online', this.backOnline)
  }

  /** Fetches the annotations – once, and again on request after a failure. Resolves to whether they are here. */
  load(): Promise<boolean> {
    if (this.availability === 'loaded') return Promise.resolve(true)
    if (this.loading) return this.loading
    const abort = new AbortController()
    this.aborts.push(abort)
    const patience = this.options.offline ? window.setTimeout(() => abort.abort(), OFFLINE_PATIENCE_MS) : undefined
    this.loading = this.sync
      .load(abort.signal)
      .then(() => {
        this.availability = 'loaded'
        return true
      })
      .catch(() => {
        this.availability = 'missing'
        return false
      })
      .finally(() => {
        window.clearTimeout(patience)
        this.loading = null
        if (!this.destroyed) {
          this.showWarning()
          this.options.onSettled()
        }
      })
    return this.loading
  }

  /** The writing view opened (with its own warning) or closed (`null`). */
  setWritingWarning(warning: Warning | null): void {
    this.writingWarning = warning
  }

  showWarning(): void {
    const { offline } = this.options
    let text: string | null = null
    let quiet = false
    let title = ''
    if (this.saveState === 'error') {
      text = t('Nicht gespeichert')
      title = t(':message Neuer Versuch folgt – nichts geht verloren.', {
        message: this.saveMessage ?? t('Der Server antwortet nicht.'),
      })
    } else if (this.availability === 'missing') {
      quiet = true
      text = offline ? t('Offline – ohne Anmerkungen') : t('Anmerkungen nicht geladen')
      title = offline
        ? t('In der Offline-Ansicht lassen sich Anmerkungen weder zeigen noch speichern.')
        : t('Die Anmerkungen ließen sich nicht laden. Schreiben geht erst wieder, wenn sie da sind.')
    }
    this.options.warning.set(text, quiet, title)
    this.writingWarning?.set(this.saveState === 'error' ? text : null, false, title)
  }

  destroy(): void {
    // Whatever is still pending goes to the server now – the viewer does not wait for it.
    this.sync.destroy()
    this.destroyed = true
    for (const abort of this.aborts) abort.abort()
    window.removeEventListener('online', this.backOnline)
  }

  /** When the connection returns, the annotations are no longer missing. */
  private readonly backOnline = (): void => {
    if (this.availability === 'missing' && !this.options.offline) void this.load()
  }
}
