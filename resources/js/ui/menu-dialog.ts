/**
 * The context menu on the phone: an ordinary dialog – floating popovers are
 * hard to hit there. Submenus replace the list, with a way back.
 */
import { t } from '../lib/i18n'
import { haptic } from '../lib/haptics'
import { openDialog } from './dialog'
import { h, iconElement } from './dom'
import { entriesOf, type MenuEntry } from './menu-entries'
import { itemButton, staticRow } from './menu-rows'

interface DialogLevel {
  label: string
  entries: MenuEntry[]
}

/** Opens the menu as a dialog; `onClosed` runs once when it closes. Returns how to close it. */
export function openMenuDialog(entries: MenuEntry[], onClosed: () => void): { close: () => void } {
  // If the menu starts with a title, it becomes the dialog's title.
  const [head, ...rest] = entries
  const levels: DialogLevel[] = [
    head?.type === 'title' ? { label: head.label, entries: rest } : { label: t('Optionen'), entries },
  ]

  const handle = openDialog({
    labelledBy: 'menu-dialog-title',
    onClose: onClosed,
    build: () => undefined,
  })

  const entryRow = (entry: MenuEntry, render: () => void): HTMLElement | null => {
    const row = staticRow(entry, handle.close)
    if (row) return row
    if (entry.type === 'submenu') {
      const button = itemButton(entry.label, entry.icon, false, false, true)
      button.addEventListener('click', () => {
        haptic('tap')
        levels.push({ label: entry.label, entries: entriesOf(entry) })
        render()
      })
      return button
    }
    if (entry.type !== 'item') return null
    const button = itemButton(entry.label, entry.icon, entry.checked, entry.danger, false)
    button.disabled = Boolean(entry.disabled)
    button.addEventListener('click', () => {
      haptic('select')
      handle.close()
      void entry.onSelect()
    })
    return button
  }

  const render = () => {
    const { box, close } = handle
    const level = levels[levels.length - 1]
    if (!level) return
    box.replaceChildren()
    const parent = levels[levels.length - 2]
    if (parent) {
      box.append(
        h(
          'button',
          {
            type: 'button',
            class: 'menu-dialog__back',
            onclick: () => {
              levels.pop()
              render()
            },
          },
          iconElement('chevronLeft'),
          h('span', {}, parent.label),
        ),
      )
    }
    box.append(h('h2', { class: 'dialog__title', id: 'menu-dialog-title' }, level.label))
    const list = h('div', { class: 'menu-dialog__list', role: 'menu' })
    for (const entry of level.entries) {
      const row = entryRow(entry, render)
      if (row) list.append(row)
    }
    box.append(
      list,
      h(
        'div',
        { class: 'dialog__actions' },
        h('button', { type: 'button', class: 'button', onclick: close }, t('Abbrechen')),
      ),
    )
  }
  render()
  return { close: handle.close }
}
