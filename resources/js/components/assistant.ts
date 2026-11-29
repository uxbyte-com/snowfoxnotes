/**
 * The assistant's chat panel.
 *
 * The tool loop runs on the server; here things are only shown and decided.
 * Answers arrive line by line and are written along as they form. Changing
 * tools appear as cards that only take effect with "Übernehmen".
 */
import { resetChat, streamChat, type ChatEntry } from '../assistant/chat-stream'
import { installAssistantSwipe } from '../assistant/edge-swipe'
import {
  applyChatEvent,
  decideAllPending,
  errorEntry,
  hasPendingAction,
  pendingCount,
  withoutEmptyAnswers,
} from '../assistant/transcript'
import { ElementData, QueryParam, Selector, queryParam } from '../lib/dom-contract'
import { errorMessage } from '../lib/errors'
import { LivewireEvent, dispatchLivewire } from '../lib/events'
import { haptic } from '../lib/haptics'
import { t } from '../lib/i18n'
import { safeMarkdown } from '../lib/safe-markdown'
import { lockScroll } from '../lib/scroll-lock'
import { isCompact } from '../lib/viewport'
import type { AlpineThis } from '../types/alpine'
import { iconSvg } from '../ui/dom'
import { assistantDictation, type DictationMethods, type DictationState } from './assistant-dictation'

/** Starting points for an empty conversation – in the page language. */
function suggestions(): string[] {
  return [
    t('Fasse die offene Notiz in drei Sätzen zusammen'),
    t('Lege einen Ordner „Projekte“ an'),
    t('Formuliere die offene Notiz freundlicher'),
  ]
}

/** The input grows with its text up to this height. */
const MAX_INPUT_HEIGHT = 120

export interface AssistantConfig {
  configured: boolean
  dictation: boolean
  entries: ChatEntry[]
  settingsUrl: string
}

interface AssistantState {
  open: boolean
  configured: boolean
  dictation: boolean
  entries: ChatEntry[]
  settingsUrl: string
  suggestions: string[]
  draft: string
  busy: boolean
  /** Proposals wait for a decision – no new message until then. */
  awaiting: boolean
  noteTitle: string
}

/** Both live inside `<template x-if="open">` – gone while the panel is closed (an answer may still be streaming). */
interface AssistantRefs extends Record<string, HTMLElement | undefined> {
  input?: HTMLTextAreaElement
  scroll?: HTMLElement
}

interface AssistantMethods {
  init(this: This): void
  destroy(this: This): void
  icon(name: string): string
  render(text: string): string
  show(this: This): void
  hide(this: This): void
  scrollDown(this: This): void
  grow(element: HTMLTextAreaElement): void
  pendingCount(this: This): number
  submit(this: This): void
  send(this: This, text: string): void
  decide(this: This, callId: string, accept: boolean): void
  decideAll(this: This, accept: boolean): void
  cancel(this: This): void
  clear(this: This): Promise<void>
  stream(this: This, body: { message?: string; decisions?: Record<string, boolean> }): Promise<void>
}

type AssistantComponent = AssistantState & AssistantMethods & DictationState & DictationMethods
export type AssistantThis = AlpineThis<AssistantComponent, AssistantRefs>
type This = AssistantThis

/** With a PDF open: the page currently in view. */
function visiblePdfPage(): number | null {
  const page = Number(document.querySelector<HTMLElement>(Selector.pdfHost)?.dataset[ElementData.currentPage])
  return Number.isFinite(page) && page > 0 ? page : null
}

export function assistant(config: AssistantConfig): AssistantComponent {
  // Runtime handles that must not become reactive Alpine state.
  let abort: AbortController | null = null
  let unlockScroll: (() => void) | null = null
  let removeSwipe: (() => void) | null = null

  return {
    open: false,
    configured: config.configured,
    dictation: config.dictation,
    entries: config.entries,
    settingsUrl: config.settingsUrl,
    suggestions: suggestions(),
    draft: '',
    busy: false,
    awaiting: hasPendingAction(config.entries),
    noteTitle: '',
    ...assistantDictation(),

    init() {
      removeSwipe = installAssistantSwipe({
        isOpen: () => this.open,
        show: () => this.show(),
        hide: () => this.hide(),
      })
    },

    // Gone after `wire:navigate`: a gesture left behind would open a panel nobody can close – with the app locked.
    destroy() {
      removeSwipe?.()
      removeSwipe = null
      abort?.abort()
      if (this.open) this.hide()
    },

    icon(name) {
      return iconSvg(name)
    },

    render(text) {
      return safeMarkdown(text)
    },

    show() {
      this.open = true
      this.noteTitle = document.querySelector<HTMLInputElement>(Selector.editorTitle)?.value ?? ''
      // On phones the panel covers everything – nothing beneath may scroll.
      if (isCompact()) unlockScroll = lockScroll('app')
      document.documentElement.dataset.chat = 'open'
      void this.$nextTick(() => {
        this.scrollDown()
        this.$refs.input?.focus()
      })
    },

    hide() {
      this.open = false
      // The microphone must not keep listening behind a closed panel.
      void this.stopRecording(false)
      unlockScroll?.()
      unlockScroll = null
      delete document.documentElement.dataset.chat
      document.documentElement.style.removeProperty('--chat')
    },

    scrollDown() {
      const element = this.$refs.scroll
      if (element) element.scrollTop = element.scrollHeight
    },

    grow(element) {
      element.style.height = 'auto'
      element.style.height = `${Math.min(element.scrollHeight, MAX_INPUT_HEIGHT)}px`
    },

    pendingCount() {
      return pendingCount(this.entries)
    },

    submit() {
      const text = this.draft.trim()
      if (!text) return
      this.draft = ''
      if (this.$refs.input) this.$refs.input.style.height = 'auto'
      this.send(text)
    },

    send(text) {
      if (this.busy || this.awaiting) return
      this.entries.push({ id: `u${Date.now()}`, role: 'user', text })
      void this.stream({ message: text })
    },

    // Not while an answer is still coming: a second stream would race the first one on the server.
    decide(callId, accept) {
      if (this.busy) return
      void this.stream({ decisions: { [callId]: accept } })
    },

    decideAll(accept) {
      if (this.busy) return
      void this.stream({ decisions: decideAllPending(this.entries, accept) })
    },

    cancel() {
      abort?.abort()
      this.busy = false
    },

    async clear() {
      abort?.abort()
      this.entries = []
      this.awaiting = false
      await resetChat()
    },

    /** One round with the server – reads the answer line by line. */
    async stream(body) {
      this.busy = true
      this.awaiting = false
      const controller = new AbortController()
      abort = controller
      try {
        await streamChat(
          { ...body, noteId: queryParam(QueryParam.note), page: visiblePdfPage() },
          (event) => {
            const outcome = applyChatEvent(this.entries, event)
            if (outcome.changedNotes) {
              // Redraw the columns – and the editor when its note is affected.
              dispatchLivewire(LivewireEvent.treeChanged)
              for (const id of outcome.changedNotes) dispatchLivewire(LivewireEvent.assistantChangedNote, { id })
            }
            if (outcome.awaiting) {
              this.awaiting = true
              haptic('select')
            }
            void this.$nextTick(() => this.scrollDown())
          },
          controller.signal,
        )
      } catch (error) {
        const aborted = error instanceof DOMException && error.name === 'AbortError'
        const message = errorMessage(error, t('Unerwarteter Fehler.'))
        this.entries.push(errorEntry(aborted ? t('Abgebrochen.') : message))
      } finally {
        // A cancelled stream finishing late must not reset the one started after it.
        if (abort === controller) {
          this.busy = false
          abort = null
        }
        this.entries = withoutEmptyAnswers(this.entries)
        void this.$nextTick(() => this.scrollDown())
      }
    },
  }
}
