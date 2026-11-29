/**
 * Small DOM helpers for the parts of the UI that live outside Livewire (menus,
 * dialogs, editor bars). They hang off `document.body`, so no component
 * re-render tears them down.
 */
import icons from '../../data/icons.json'

/** Every icon name in resources/data/icons.json – the catalog shared with Blade's <x-icon>. */
export type IconName = keyof typeof icons

const PATHS: Record<string, string> = icons

export function iconSvg(name: string, className = ''): string {
  return `<svg class="icon ${className}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${PATHS[name] ?? ''}</svg>`
}

export function iconElement(name: string, className = ''): SVGElement {
  const holder = document.createElement('span')
  holder.innerHTML = iconSvg(name, className)
  return holder.firstElementChild as SVGElement
}

export type Child = Node | string | null | undefined | false

/** Attribute values: primitives as text, anything else is a programming error. */
function attributeText(value: unknown): string {
  if (typeof value === 'string') return value
  if (typeof value === 'number' || typeof value === 'boolean' || typeof value === 'bigint') return String(value)
  throw new TypeError(`Unsupported attribute value: ${typeof value}`)
}

/** `h('button', { class: 'x', onclick }, 'Text')` – enough JSX for a menu. */
export function h<K extends keyof HTMLElementTagNameMap>(
  tag: K,
  props: Record<string, unknown> = {},
  ...children: Child[]
): HTMLElementTagNameMap[K] {
  const element = document.createElement(tag)
  for (const [key, value] of Object.entries(props)) {
    if (value === undefined || value === null || value === false) continue
    if (key.startsWith('on') && typeof value === 'function') {
      element.addEventListener(key.slice(2).toLowerCase(), value as EventListener)
    } else if (key === 'style' && typeof value === 'object') {
      Object.assign(element.style, value)
    } else if (key === 'class') {
      element.className = attributeText(value)
    } else if (value === true) {
      element.setAttribute(key, '')
    } else {
      element.setAttribute(key, attributeText(value))
    }
  }
  fill(element, ...children)
  return element
}

/** Appends children, skipping empty slots (null, undefined, false). */
export function fill(parent: Element, ...children: Child[]): void {
  for (const child of children) {
    if (child === null || child === undefined || child === false) continue
    parent.append(child)
  }
}
