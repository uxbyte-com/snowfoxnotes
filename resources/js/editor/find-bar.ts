/**
 * The find bar above the text (⌘F): term field, "2/7" counter, previous/next.
 * The positions themselves are computed by the FindInNote extension.
 */
import { t } from '../lib/i18n'
import type { Editor } from '@tiptap/core'
import { h, iconElement } from '../ui/dom'
import { activeFind, setFindTerm, stepFind, type FindSummary } from './extensions/find-in-note'

export interface FindBar {
  element: HTMLDivElement
  open(): void
  show(summary: FindSummary): void
}

function quietButton(icon: 'chevronLeft' | 'chevronRight' | 'close', label: string): HTMLButtonElement {
  return h(
    'button',
    { type: 'button', class: 'icon-button icon-button--quiet', 'aria-label': label, title: label },
    iconElement(icon),
  )
}

export function createFindBar(editor: () => Editor): FindBar {
  const field = h('input', {
    class: 'findbar__input',
    type: 'text',
    placeholder: t('Im Text finden'),
    'aria-label': t('Im Text finden'),
  })
  const count = h('span', { class: 'findbar__count', 'aria-live': 'polite' })
  const back = quietButton('chevronLeft', t('Vorherige Fundstelle'))
  const next = quietButton('chevronRight', t('Nächste Fundstelle'))
  const close = quietButton('close', t('Suche schließen'))
  const element = h(
    'div',
    { class: 'findbar', role: 'search', hidden: true },
    h('div', { class: 'findbar__field' }, iconElement('search'), field, count),
    back,
    next,
    close,
  )

  const step = (direction: 1 | -1) => stepFind(editor().view, direction)
  const hide = () => {
    setFindTerm(editor().view, '')
    element.hidden = true
    editor().commands.focus(undefined, { scrollIntoView: false })
  }

  field.addEventListener('input', () => setFindTerm(editor().view, field.value))
  field.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault()
      step(event.shiftKey ? -1 : 1)
    } else if (event.key === 'Escape') {
      event.preventDefault()
      hide()
    }
  })
  back.addEventListener('click', () => step(-1))
  next.addEventListener('click', () => step(1))
  close.addEventListener('click', hide)

  return {
    element,
    open() {
      element.hidden = false
      field.focus()
      field.select()
    },
    show(summary) {
      count.textContent = summary.term.trim()
        ? summary.count > 0
          ? `${summary.index + 1}/${summary.count}`
          : t('nichts')
        : ''
      back.disabled = summary.count === 0
      next.disabled = summary.count === 0
      // Bring the chosen match into view – it is often further down.
      const instance = editor()
      const found = activeFind(instance.state)
      if (!found) return
      const node = instance.view.domAtPos(found.from).node
      const target = node.nodeType === Node.TEXT_NODE ? node.parentElement : (node as HTMLElement)
      target?.scrollIntoView?.({ block: 'center', behavior: 'smooth' })
    },
  }
}
