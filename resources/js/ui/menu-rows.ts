/**
 * Rows shared by the popover and the phone dialog.
 */
import { haptic } from '../lib/haptics'
import { h, iconElement } from './dom'
import type { MenuColorChoice, MenuEntry, MenuIconChoice } from './menu-entries'

/** An item or submenu row; `arrow` marks one that opens a submenu. */
export function itemButton(
  label: string,
  icon?: string,
  checked?: boolean,
  danger?: boolean,
  arrow?: boolean,
): HTMLButtonElement {
  return h(
    'button',
    { type: 'button', role: 'menuitem', class: `menu__item${danger ? ' menu__item--danger' : ''}` },
    icon ? iconElement(icon, 'menu__item-icon') : null,
    h('span', { class: 'menu__label' }, label),
    checked ? iconElement('check', 'menu__check') : null,
    arrow ? iconElement('chevronRight', 'menu__arrow') : null,
  )
}

function iconsRow(entry: MenuIconChoice, close: () => void): HTMLElement {
  return h(
    'div',
    { class: 'menu__icons' },
    ...entry.options.map((option) =>
      h(
        'button',
        {
          type: 'button',
          class: `menu__icon${option.id === entry.current ? ' menu__icon--on' : ''}`,
          title: option.label,
          'aria-label': option.label,
          onclick: () => {
            haptic('select')
            close()
            entry.onSelect(option.id)
          },
        },
        iconElement(option.id),
      ),
    ),
  )
}

function colorsRow(entry: MenuColorChoice, close: () => void): HTMLElement {
  return h(
    'div',
    { class: 'menu__colors' },
    ...entry.options.map((option) =>
      h('button', {
        type: 'button',
        class: `menu__color${option.id === entry.current ? ' menu__color--on' : ''}`,
        style: { background: option.value, color: option.value },
        title: option.label,
        'aria-label': option.label,
        onclick: () => {
          haptic('select')
          close()
          entry.onSelect(option.id)
        },
      }),
    ),
  )
}

/** Rows that look the same in popover and dialog; null for item/submenu, which differ. */
export function staticRow(entry: MenuEntry, close: () => void): HTMLElement | null {
  switch (entry.type) {
    case 'separator':
      return h('div', { class: 'menu__separator' })
    case 'title':
      return h('div', { class: 'menu__section-title' }, entry.label)
    case 'icons':
      return iconsRow(entry, close)
    case 'colors':
      return colorsRow(entry, close)
    default:
      return null
  }
}
