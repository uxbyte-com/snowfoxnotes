/**
 * The sparkle button in the floating bar: rewrites the selection. The
 * suggestion appears next to it and replaces only on request.
 */
import { t } from '../../lib/i18n'
import type { Editor } from '@tiptap/core'
import { complete } from '../../lib/assistant-client'
import { markdownToHtml } from '../../lib/markdown'
import { h, iconElement } from '../../ui/dom'
import { openMenuBelow } from '../../ui/menu'
import { errorMessage } from '../../lib/errors'

interface QuickAction {
  /** In the page language – a getter, read when the menu opens. */
  label: string
  /**
   * Instruction for the model – German in either page language: it keeps the
   * text's own language, so the page language does not matter here.
   */
  instruction: string
}

const ACTIONS: QuickAction[] = [
  {
    get label() {
      return t('Umformulieren')
    },
    instruction: 'Formuliere den Text neu. Sinn, Sprache und ungefähre Länge bleiben erhalten.',
  },
  {
    get label() {
      return t('Kürzen')
    },
    instruction: 'Kürze den Text deutlich, ohne Wesentliches wegzulassen.',
  },
  {
    get label() {
      return t('Ausformulieren')
    },
    instruction: 'Formuliere den Text ausführlicher aus und ergänze sinnvolle Übergänge.',
  },
  {
    get label() {
      return t('Rechtschreibung')
    },
    instruction: 'Korrigiere Rechtschreibung, Zeichensetzung und Grammatik. Stil und Inhalt bleiben unverändert.',
  },
]

const ANSWER_RULES =
  'Antworte ausschließlich mit dem Ergebnis, ohne Einleitung, ohne Anführungszeichen und ohne Erklärung. Behalte Markdown-Auszeichnungen bei.'

interface Draft {
  editor: Editor
  close: () => void
}

/** The draft currently on screen – only one at a time. */
let openDraft: Draft | null = null

/** Closes the draft of `editor`, if one is open – the box must not outlive its editor. */
export function closeQuickDraft(editor: Editor): void {
  if (openDraft?.editor === editor) openDraft.close()
}

/** `onAccepted` runs once AI text replaced the selection. */
export function quickActions(editor: Editor, anchor: HTMLElement, onAccepted: () => void = () => {}): void {
  openMenuBelow(
    anchor,
    ACTIONS.map((action) => ({
      type: 'item' as const,
      label: action.label,
      icon: 'sparkles',
      onSelect: () => start(editor, action, onAccepted),
    })),
  )
}

function start(editor: Editor, action: QuickAction, onAccepted: () => void): void {
  const { from, to } = editor.state.selection
  const source = editor.state.doc.textBetween(from, to, '\n')
  if (!source.trim()) return
  openDraft?.close()

  const coords = editor.view.coordsAtPos(from)
  const controller = new AbortController()
  const body = h('div', { class: 'ai-draft__body' }, t('Einen Moment …'))
  const dismiss = h('button', { type: 'button', class: 'pill-button pill-button--quiet' }, t('Abbrechen'))
  const accept = h('button', { type: 'button', class: 'pill-button', disabled: true }, t('Ersetzen'))
  const box = h(
    'div',
    { class: 'ai-draft', style: { left: `${coords.left}px`, top: `${coords.bottom + 10}px` } },
    h('div', { class: 'ai-draft__head' }, iconElement('sparkles'), h('span', {}, action.label)),
    body,
    h('div', { class: 'ai-draft__buttons' }, dismiss, accept),
  )
  document.body.append(box)

  let text = ''
  const draft: Draft = {
    editor,
    close: () => {
      controller.abort()
      box.remove()
      if (openDraft === draft) openDraft = null
    },
  }
  const close = draft.close
  openDraft = draft
  dismiss.addEventListener('click', close)
  accept.addEventListener('click', () => {
    editor.chain().focus().insertContentAt({ from, to }, markdownToHtml(text)).run()
    onAccepted()
    close()
  })

  complete(
    [
      { role: 'system', content: `${action.instruction} ${ANSWER_RULES}` },
      { role: 'user', content: source },
    ],
    {
      signal: controller.signal,
      onDelta: (piece) => {
        text += piece
        body.textContent = text
      },
    },
  )
    .then((result) => {
      text = result
      body.textContent = result
      accept.disabled = false
      dismiss.textContent = t('Verwerfen')
    })
    .catch((error: unknown) => {
      if (controller.signal.aborted) return
      body.classList.add('ai-draft__body--error')
      body.textContent = errorMessage(error, t('Die Anfrage ist fehlgeschlagen.'))
      dismiss.textContent = t('Schließen')
    })
}
