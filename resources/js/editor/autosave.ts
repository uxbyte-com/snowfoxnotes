/**
 * Saving while typing.
 *
 * TipTap works on HTML in the browser; the server stores markdown. The text is
 * converted and delivered 350 ms after the last input – without re-rendering
 * the Livewire component, otherwise the caret would jump.
 *
 * Nothing may get lost: if saving fails, the text stays dirty, a banner says
 * so, and saving is retried with growing pauses until it succeeds.
 *
 * Every save names the revision it was written on; the server keeps the other
 * state as a version when they differ. So only one save is on its way at a
 * time – the next one waits for the revision the previous one returns.
 */
import type { Editor } from '@tiptap/core'
import { t } from '../lib/i18n'
import { htmlToMarkdown } from '../lib/markdown'

const SAVE_DELAY_MS = 350
/** First retry after a failed save – doubled each time up to the maximum. */
const FIRST_RETRY_MS = 4000
const MAX_RETRY_MS = 60_000

export interface SaveResult {
  revision: number
  conflict: boolean
}

export interface AutosaveOptions {
  editor: () => Editor
  initialMarkdown: string
  initialRevision: number
  editable: boolean
  save: (markdown: string, base: number) => Promise<SaveResult>
  onBanner: (text: string | null) => void
  onSaved?: () => void
}

export interface Autosave {
  schedule: () => void
  flush: () => void
  isDirty: () => boolean
  revision: () => number
  /**
   * The server moved the revision from `from` to `to` without touching the
   * text (title, labels). Taken over only if this editor was on `from` –
   * otherwise someone else changed the note in between, and that must still
   * count as a conflict.
   */
  adoptRevision: (from: number, to: number) => void
  destroy: () => void
}

export function createAutosave(options: AutosaveOptions): Autosave {
  let revision = options.initialRevision
  /** What the server holds – `null` after a failed save, so the retry sends whatever is there (even an empty note). */
  let lastSaved: string | null = options.initialMarkdown
  let dirty = false
  let timer: number | undefined
  let retryDelay = FIRST_RETRY_MS
  let saving = false
  /** A save was asked for while another one was on its way. */
  let saveAgain = false
  /** The text at the moment the editor went away – a save still due afterwards sends this. */
  let lastText: string | null = null

  const plan = (delay: number) => {
    window.clearTimeout(timer)
    timer = window.setTimeout(() => void save(), delay)
  }

  async function save(): Promise<void> {
    window.clearTimeout(timer)
    timer = undefined
    if (saving) {
      saveAgain = true
      return
    }
    const editor = options.editor()
    if (!options.editable) return
    if (editor.isDestroyed && lastText === null) return
    const markdown = editor.isDestroyed ? (lastText ?? '') : htmlToMarkdown(editor.getHTML())
    if (markdown === lastSaved) {
      dirty = false
      return
    }
    lastSaved = markdown
    saving = true
    try {
      const result = await options.save(markdown, revision)
      revision = result.revision || revision
      retryDelay = FIRST_RETRY_MS
      if (timer === undefined && !saveAgain) dirty = false
      if (result.conflict) {
        options.onBanner(
          t('Diese Notiz wurde zwischendurch woanders geändert. Der andere Stand liegt im Versionsverlauf.'),
        )
      }
      options.onSaved?.()
    } catch {
      // Forget what was "saved" so the next attempt sends it again.
      lastSaved = null
      options.onBanner(
        t('Nicht gespeichert – der Server ist gerade nicht erreichbar. Es wird gleich noch einmal versucht.'),
      )
      // The planned retry covers a save asked for meanwhile.
      saveAgain = false
      plan(retryDelay)
      retryDelay = Math.min(retryDelay * 2, MAX_RETRY_MS)
    } finally {
      saving = false
      if (saveAgain) {
        saveAgain = false
        void save()
      }
    }
  }

  const flush = () => {
    if (timer !== undefined) void save()
  }
  const onHide = () => flush()
  window.addEventListener('pagehide', onHide)
  document.addEventListener('visibilitychange', onHide)

  return {
    schedule() {
      dirty = true
      plan(SAVE_DELAY_MS)
    },
    flush,
    isDirty: () => dirty,
    revision: () => revision,
    adoptRevision(from, to) {
      if (revision === from) revision = to
    },
    // Switching notes while a save is on its way: that save's follow-up, or a
    // retry after a failure, runs once the editor is gone – it sends the text
    // kept here instead of dropping the last keystrokes.
    destroy() {
      const editor = options.editor()
      if (options.editable && !editor.isDestroyed) lastText = htmlToMarkdown(editor.getHTML())
      if (dirty || timer !== undefined) void save()
      window.removeEventListener('pagehide', onHide)
      document.removeEventListener('visibilitychange', onHide)
    },
  }
}
