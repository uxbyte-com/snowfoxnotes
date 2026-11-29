/**
 * The picker for a typed "/" or "@" – keyboard and mouse alike. Both lists
 * look the same and position themselves the same way.
 */
import { keyboardInset } from '../../lib/viewport'
import { h, iconElement } from '../../ui/dom'
import type { SuggestState } from '../extensions/suggestion-state'

/** Distance from the viewport edges and from the caret line. */
const VIEWPORT_MARGIN = 10
const CARET_GAP = 6

export interface SuggestItem {
  key: string
  icon: string
  label: string
  hint: string
}

export class SuggestMenu<T> {
  private element: HTMLDivElement | null = null
  private index = 0
  private query = ''
  private items: T[] = []
  private select: (item: T) => void = () => undefined

  constructor(
    private readonly describe: (item: T) => SuggestItem,
    private readonly title: string | null,
    private readonly empty: (query: string) => string,
  ) {}

  update(state: SuggestState<T> | null): void {
    if (!state || !state.rect) {
      this.close()
      return
    }
    if (state.query !== this.query) this.index = 0
    this.query = state.query
    this.items = state.items
    this.select = state.select
    this.index = Math.min(this.index, Math.max(0, this.items.length - 1))
    this.render()
    this.place(state.rect)
  }

  /** Arrow keys, Enter, Tab. true = key consumed. */
  keydown(event: KeyboardEvent): boolean {
    if (!this.element || this.items.length === 0) return false
    if (event.key === 'ArrowDown') {
      this.index = (this.index + 1) % this.items.length
      this.render()
      return true
    }
    if (event.key === 'ArrowUp') {
      this.index = (this.index - 1 + this.items.length) % this.items.length
      this.render()
      return true
    }
    if (event.key === 'Enter' || event.key === 'Tab') {
      const item = this.items[this.index]
      if (item) this.select(item)
      return true
    }
    return false
  }

  close(): void {
    this.element?.remove()
    this.element = null
  }

  private render(): void {
    if (!this.element) {
      this.element = h('div', { class: 'menu slash-menu', role: 'listbox' })
      document.body.append(this.element)
    }
    const children: Node[] = []
    if (this.title) children.push(h('div', { class: 'slash-menu__title' }, this.title))
    if (this.items.length === 0) {
      children.push(h('div', { class: 'slash-menu__empty' }, this.empty(this.query)))
    }
    this.items.forEach((item, position) => {
      const info = this.describe(item)
      const on = position === this.index
      const button = h(
        'button',
        {
          type: 'button',
          role: 'option',
          'aria-selected': String(on),
          'data-selected': String(on),
          class: `menu__item slash-menu__item${on ? ' slash-menu__item--on' : ''}`,
          onmouseenter: () => {
            if (this.index !== position) {
              this.index = position
              this.render()
            }
          },
          onmousedown: (event: Event) => event.preventDefault(),
          onclick: () => this.select(item),
        },
        h('span', { class: 'slash-menu__icon' }, iconElement(info.icon)),
        h(
          'span',
          { class: 'menu__label' },
          h('span', { class: 'slash-menu__label' }, info.label),
          h('span', { class: 'slash-menu__hint' }, info.hint),
        ),
      )
      children.push(button)
    })
    this.element.replaceChildren(...children)
    this.element.querySelector<HTMLElement>('[data-selected="true"]')?.scrollIntoView?.({ block: 'nearest' })
  }

  private place(rect: DOMRect): void {
    const element = this.element
    if (!element) return
    const size = element.getBoundingClientRect()
    const below = rect.bottom + CARET_GAP
    // iOS does not shrink innerHeight for the keyboard – what it covers does not count as room.
    const fitsBelow = below + size.height + VIEWPORT_MARGIN <= window.innerHeight - keyboardInset()
    element.style.left = `${Math.max(VIEWPORT_MARGIN, Math.min(rect.left, window.innerWidth - size.width - VIEWPORT_MARGIN))}px`
    element.style.top = `${fitsBelow ? below : Math.max(VIEWPORT_MARGIN, rect.top - size.height - CARET_GAP)}px`
  }
}
