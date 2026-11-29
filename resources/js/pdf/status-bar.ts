/**
 * Small building blocks for the bars of the viewer and the writing view.
 */
import { h, iconElement } from '../ui/dom'

/** A quiet icon button, like everywhere in the app. */
export function iconButton(
  icon: string,
  label: string,
  onClick: (button: HTMLButtonElement) => void,
  title = label,
): HTMLButtonElement {
  const button = h(
    'button',
    { type: 'button', class: 'icon-button icon-button--quiet', 'aria-label': label, title },
    iconElement(icon),
  )
  button.addEventListener('click', () => onClick(button))
  return button
}

export function setButtonBusy(button: HTMLButtonElement, busy: boolean, icon = 'download'): void {
  button.disabled = busy
  button.replaceChildren(busy ? h('span', { class: 'spinner spinner--small' }) : iconElement(icon))
}

/** How long a transient hint replaces the status text. */
const HINT_MS = 4000

/**
 * The status in the bar: "3 von 12" – or, for a few seconds, a short message
 * in its place, e.g. when a download failed.
 */
export class StatusBadge {
  readonly element: HTMLSpanElement
  private text = ''
  private timer: number | undefined

  constructor() {
    this.element = h('span', { class: 'pdf__status', role: 'status' })
  }

  set(text: string): void {
    this.text = text
    if (this.timer === undefined) this.element.textContent = text
  }

  hint(text: string): void {
    window.clearTimeout(this.timer)
    this.element.textContent = text
    this.timer = window.setTimeout(() => {
      this.timer = undefined
      this.element.textContent = this.text
    }, HINT_MS)
  }

  destroy(): void {
    window.clearTimeout(this.timer)
  }
}

/**
 * A lasting hint next to the status – above all "Nicht gespeichert".
 *
 * It blocks nothing. Whoever keeps writing keeps writing; the hint only says
 * honestly that the server does not have it yet, and disappears once it does.
 */
export class Warning {
  readonly element: HTMLSpanElement

  constructor() {
    this.element = h('span', { class: 'pdf__warning', role: 'status', hidden: true })
  }

  set(text: string | null, quiet = false, title = ''): void {
    this.element.hidden = text === null
    this.element.classList.toggle('pdf__warning--quiet', quiet)
    this.element.title = title || text || ''
    this.element.replaceChildren()
    if (text !== null) this.element.append(iconElement(quiet ? 'info' : 'cloudOff'), h('span', {}, text))
  }
}
