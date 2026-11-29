/**
 * The context menu on the desktop: a popover at the pointer or below a
 * trigger, with submenus that unfold to the side.
 */
import { h } from './dom'
import { entriesOf, type MenuEntry } from './menu-entries'
import { itemButton, staticRow } from './menu-rows'

export interface MenuAnchor {
  x: number
  y: number
  /** The menu ends at the anchor instead of starting there – for triggers at the bottom edge. */
  above?: boolean
}

export type Side = 'left' | 'right'

/** Delayed closing, so the path to a submenu does not break off. */
const CLOSE_DELAY_MS = 260
const SUBMENU_GAP = 5
const VIEWPORT_MARGIN = 8

interface SubmenuTrigger {
  row: DOMRect
  menu: DOMRect
}

/** One level of a popover menu and the timers that keep its submenu open. */
interface Layer {
  element: HTMLElement
  keepOpen: () => void
}

export class PopoverMenu {
  private readonly layers: Layer[] = []
  private readonly overlay = h('div', { class: 'overlay' })
  private closed = false

  /** @param onClosed runs once when the menu closes, however that happens. */
  constructor(
    private readonly anchor: MenuAnchor,
    private readonly side: Side,
    entries: MenuEntry[],
    private readonly onClosed: () => void,
  ) {
    this.overlay.addEventListener('pointerdown', this.close)
    this.overlay.addEventListener('contextmenu', (event) => {
      event.preventDefault()
      this.close()
    })
    window.addEventListener('keydown', this.onKey, true)
    window.addEventListener('resize', this.close)
    document.body.append(this.overlay)
    this.renderLayer(entries, 0)
  }

  readonly close = (): void => {
    if (this.closed) return
    this.closed = true
    this.overlay.remove()
    for (const layer of this.layers) layer.element.remove()
    window.removeEventListener('keydown', this.onKey, true)
    window.removeEventListener('resize', this.close)
    this.onClosed()
  }

  private readonly onKey = (event: KeyboardEvent): void => {
    if (event.key === 'Escape') {
      event.stopPropagation()
      this.close()
    }
  }

  private removeLayersFrom(depth: number): void {
    for (const layer of this.layers.splice(depth)) layer.element.remove()
  }

  private renderLayer(list: MenuEntry[], depth: number, trigger?: SubmenuTrigger): HTMLElement {
    // Deeper levels disappear as soon as a new one opens.
    this.removeLayersFrom(depth)
    const menu = h('div', { class: 'menu', role: 'menu' })
    menu.addEventListener('contextmenu', (event) => event.preventDefault())
    menu.addEventListener('pointerdown', (event) => event.stopPropagation())

    let closeTimer: number | undefined
    let openIndex: number | null = null
    let pinned = false
    const closeSubmenu = () => {
      window.clearTimeout(closeTimer)
      this.removeLayersFrom(depth + 1)
      menu.querySelectorAll('.menu__item--open').forEach((item) => item.classList.remove('menu__item--open'))
      openIndex = null
      pinned = false
    }
    const scheduleClose = (force = false) => {
      if (pinned && !force) return
      window.clearTimeout(closeTimer)
      closeTimer = window.setTimeout(closeSubmenu, CLOSE_DELAY_MS)
    }
    // Back in the parent menu: do not close its submenu any more.
    menu.addEventListener('pointerenter', () => this.layers[depth - 1]?.keepOpen())
    this.layers[depth] = { element: menu, keepOpen: () => window.clearTimeout(closeTimer) }

    list.forEach((entry, index) => {
      const row = staticRow(entry, this.close)
      if (row) {
        menu.append(row)
        return
      }
      if (entry.type === 'submenu') {
        const button = itemButton(entry.label, entry.icon, entry.checked, false, true)
        button.setAttribute('aria-haspopup', 'menu')
        const openSubmenu = (pin: boolean) => {
          window.clearTimeout(closeTimer)
          menu.querySelectorAll('.menu__item--open').forEach((item) => item.classList.remove('menu__item--open'))
          button.classList.add('menu__item--open')
          openIndex = index
          pinned = pin
          const submenu = this.renderLayer(entriesOf(entry), depth + 1, {
            row: button.getBoundingClientRect(),
            menu: menu.getBoundingClientRect(),
          })
          submenu.addEventListener('pointerleave', () => scheduleClose())
        }
        button.addEventListener('pointerenter', () => {
          if (pinned && openIndex !== index) return
          if (openIndex !== index) openSubmenu(false)
          else window.clearTimeout(closeTimer)
        })
        button.addEventListener('pointerleave', () => scheduleClose())
        button.addEventListener('click', () => (openIndex === index && pinned ? closeSubmenu() : openSubmenu(true)))
        menu.append(h('div', { class: 'menu__submenu' }, button))
        return
      }
      if (entry.type !== 'item') return
      const button = itemButton(entry.label, entry.icon, entry.checked, entry.danger, false)
      button.disabled = Boolean(entry.disabled)
      button.addEventListener('pointerenter', () => scheduleClose(true))
      button.addEventListener('click', () => {
        this.close()
        void entry.onSelect()
      })
      menu.append(button)
    })

    document.body.append(menu)
    this.place(menu, trigger)
    return menu
  }

  private place(menu: HTMLElement, trigger?: SubmenuTrigger): void {
    // The layout size, not the painted box – it is still scaled down while fading in.
    const width = menu.offsetWidth
    const height = menu.offsetHeight
    let x = this.anchor.x
    let y = this.anchor.y
    if (trigger) {
      const toRight = trigger.menu.right + SUBMENU_GAP
      const toLeft = trigger.menu.left - width - SUBMENU_GAP
      const fitsRight = toRight + width <= window.innerWidth - VIEWPORT_MARGIN
      const fitsLeft = toLeft >= VIEWPORT_MARGIN
      const placed: Side =
        this.side === 'left' ? (fitsLeft || !fitsRight ? 'left' : 'right') : fitsRight || !fitsLeft ? 'right' : 'left'
      x = placed === 'left' ? toLeft : toRight
      menu.dataset.side = placed
      // Vertically at the row, so it is clear which entry the submenu belongs to.
      y = trigger.row.top - 5
    } else {
      if (this.side === 'left') x = this.anchor.x - width
      if (this.anchor.above) y = this.anchor.y - height
    }
    menu.style.left = `${Math.max(VIEWPORT_MARGIN, Math.min(x, window.innerWidth - width - VIEWPORT_MARGIN))}px`
    menu.style.top = `${Math.max(VIEWPORT_MARGIN, Math.min(y, window.innerHeight - height - VIEWPORT_MARGIN))}px`
  }
}
