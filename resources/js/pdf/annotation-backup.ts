/**
 * Pages whose annotations the server has not confirmed yet, kept in
 * `localStorage`. If somebody closes the window while the server does not
 * answer, the next opening finds them here and sends them on.
 */
import { normalizeAnnotations, pageKey, type PageAnnotations } from '../lib/annotations'
import type { PagePayload } from './annotation-transport'

export class AnnotationBackup {
  /** Device-persisted key prefix – the literal must not change (it holds unsynced ink). */
  private static readonly KEY_PREFIX = 'notizen:anmerkungen-offen:'

  constructor(private readonly noteId: string) {}

  static anyPending(): boolean {
    try {
      return Object.keys(localStorage).some((key) => key.startsWith(AnnotationBackup.KEY_PREFIX))
    } catch {
      return false
    }
  }

  /** Drops every waiting page – for signing out. */
  static clearAll(): void {
    try {
      for (const key of Object.keys(localStorage)) {
        if (key.startsWith(AnnotationBackup.KEY_PREFIX)) localStorage.removeItem(key)
      }
    } catch {
      // Blocked storage – nothing was kept there either.
    }
  }

  private get key(): string {
    return `${AnnotationBackup.KEY_PREFIX}${this.noteId}`
  }

  /** Every backed-up page, validated like data from the server. */
  read(): Map<number, PageAnnotations> {
    const pages = new Map<number, PageAnnotations>()
    try {
      const raw = JSON.parse(localStorage.getItem(this.key) ?? '{}') as Record<string, unknown>
      for (const [page, content] of Object.entries(raw)) {
        const number = Number(page)
        if (!Number.isInteger(number) || number < 1) continue
        // Through the same validation as everything from the server – an empty page drops out.
        const key = pageKey(this.noteId, number)
        pages.set(number, normalizeAnnotations({ [key]: content })[key] ?? { strokes: [], comments: [], updatedAt: 0 })
      }
    } catch {
      // Unreadable storage – nothing to restore.
    }
    return pages
  }

  write(page: number, payload: PagePayload): void {
    try {
      const all = JSON.parse(localStorage.getItem(this.key) ?? '{}') as Record<string, unknown>
      all[page] = payload
      localStorage.setItem(this.key, JSON.stringify(all))
    } catch {
      // Full or blocked: then only memory carries it – and the warning in the bar.
    }
  }

  remove(page: number): void {
    try {
      const all = JSON.parse(localStorage.getItem(this.key) ?? '{}') as Record<string, unknown>
      delete all[page]
      if (Object.keys(all).length === 0) localStorage.removeItem(this.key)
      else localStorage.setItem(this.key, JSON.stringify(all))
    } catch {
      // Nothing to clean up then.
    }
  }
}
