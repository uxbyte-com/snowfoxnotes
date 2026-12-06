/**
 * Alpine component around `mountEditor` – the main view with Livewire.
 *
 * The offline copy learns about saves through the Livewire `note-saved` event
 * (see app.ts), so the host needs no `onSaved` here.
 */
import { mountEditor, type EditorPayload, type MountedEditor } from '../editor/note-editor'
import { openAssistDialog, type AssistSuggestion } from '../editor/dialogs/assist-dialog'
import type { LinkTarget } from '../editor/dialogs/link-dialog'
import type { SaveResult } from '../editor/autosave'
import type { Account } from '../editor/extensions/mention-command'
import { AppEvent, LivewireEvent, dispatchLivewire, listen, listenLivewire } from '../lib/events'
import type { AlpineThis } from '../types/alpine'

interface NoteEditorRefs extends Record<string, HTMLElement> {
  content: HTMLElement
  bars: HTMLElement
  scroller: HTMLElement
}

interface NoteEditorState {
  words: number
  banner: string | null
  init(this: This): void
  destroy(): void
  focusStart(): void
  keys(event: KeyboardEvent): void
  saveThen(this: This, method: string): void
}

type This = AlpineThis<NoteEditorState, NoteEditorRefs>

/** How long typing has to rest before the AI looks for keywords again – every request costs. */
export const KEYWORD_PAUSE_MS = 4000

/**
 * What the server renders as `data-payload`. Not an argument in `x-data`:
 * a changed expression makes Alpine start the component anew, and a new
 * title alone changes the revision – the editor would rebuild on every one.
 */
function readPayload(element: HTMLElement): EditorPayload {
  return JSON.parse(element.dataset.payload ?? '{}') as EditorPayload
}

/** Accounts that can be mentioned, rendered by the server as `data-people`. */
function readPeople(content: HTMLElement): Account[] {
  try {
    const parsed = JSON.parse(content.dataset.people ?? '[]') as Array<{ id: number; name: string }>
    return parsed.map((person) => ({ id: Number(person.id), name: String(person.name) }))
  } catch {
    return []
  }
}

export function noteEditor(): NoteEditorState {
  let mounted: MountedEditor | null = null
  let keywordTimer: ReturnType<typeof setTimeout> | undefined
  const unsubscribe: Array<() => void> = []

  return {
    words: 0,
    banner: null,

    init() {
      const wire = this.$wire
      const payload = readPayload(this.$el)
      // After a pause in typing; the server sends nothing to the AI for unchanged text.
      const refreshKeywords = (delay = KEYWORD_PAUSE_MS) => {
        if (!payload.keywords) return
        clearTimeout(keywordTimer)
        keywordTimer = setTimeout(() => void wire.call('refreshKeywords', payload.id), delay)
      }
      mounted = mountEditor({
        payload,
        content: this.$refs.content,
        bars: this.$refs.bars,
        scroller: this.$refs.scroller,
        people: readPeople(this.$refs.content),
        onWords: (count) => (this.words = count),
        onBanner: (text) => (this.banner = text),
        host: {
          // With the id: the last save may arrive after the column switched to another note.
          save: async (markdown, base) => {
            const result = (await wire.call('saveContent', markdown, base, payload.id)) as SaveResult
            refreshKeywords()
            return result
          },
          linkTargets: (query) => wire.call('linkTargets', query) as Promise<LinkTarget[]>,
          mention: (userId) => wire.call('mention', userId) as Promise<boolean>,
          withdrawMention: (userId) => wire.call('withdrawMention', userId) as Promise<void>,
          remoteRevision: () => wire.call('remoteRevision') as Promise<number>,
          reload: () => void wire.call('reload'),
          markAiText: () => void wire.call('markAiText'),
          openNote: (id) => dispatchLivewire(LivewireEvent.openNote, { id }),
        },
      })
      // Written elsewhere (another device, the AI-Assistant, an import): catch up once on opening.
      refreshKeywords(0)
      unsubscribe.push(() => clearTimeout(keywordTimer))
      unsubscribe.push(listen(AppEvent.editorFind, () => mounted?.find()))
      // A new title or label is no change of text – without this the next save would look like a conflict.
      unsubscribe.push(
        listenLivewire(LivewireEvent.noteRevision, ({ id, previous, revision }) => {
          if (id === payload.id) mounted?.adoptRevision(previous, revision)
        }),
      )
      // Assistant helpers from the note menu: save first, then ask.
      unsubscribe.push(
        listen(AppEvent.noteAssist, ({ mode }) => {
          mounted?.flush()
          openAssistDialog(
            mode,
            () => wire.call('assistSuggest', mode) as Promise<AssistSuggestion>,
            async (value) => {
              await wire.call('applyAssist', mode, value)
            },
          )
        }),
      )
    },

    destroy() {
      for (const stop of unsubscribe.splice(0)) stop()
      mounted?.destroy()
      mounted = null
    },

    /** Saves what is still due, then calls `method` – the requests of one component go out in order. */
    saveThen(method) {
      mounted?.flush()
      void this.$wire.call(method)
    },

    /** Title field: Enter or arrow down jumps into the text. */
    focusStart() {
      mounted?.editor.chain().focus('start').run()
    },

    keys(event) {
      const withModifier = event.metaKey || event.ctrlKey
      if (!withModifier || !mounted) return
      const key = event.key.toLowerCase()
      if (key === 'f' && !event.shiftKey) {
        // ⌘F searches the text, not the browser page.
        event.preventDefault()
        mounted.find()
      } else if (key === 'k' && event.shiftKey) {
        event.preventDefault()
        mounted.linkNote()
      }
    },
  }
}
