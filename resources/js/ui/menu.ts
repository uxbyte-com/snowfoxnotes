/**
 * Context menus: on the desktop a popover with submenus, on the phone an
 * ordinary dialog – floating popovers are hard to hit there. Only one menu is
 * open at a time.
 */
import { isCompact } from '../lib/viewport'
import type { MenuEntry } from './menu-entries'
import { openMenuDialog } from './menu-dialog'
import { PopoverMenu, type MenuAnchor, type Side } from './menu-popover'

export {
  readOnlyEntries,
  type MenuColorChoice,
  type MenuEntry,
  type MenuIconChoice,
  type MenuItem,
  type MenuSubmenu,
} from './menu-entries'

/** Menus opened on the right part of the screen unfold to the left. */
const UNFOLD_LEFT_FROM = 0.6

interface OpenMenu {
  close: () => void
}

let current: OpenMenu | null = null

function closeMenu(): void {
  current?.close()
  current = null
}

/** Right click or long press: open at the pointer. */
export function openMenuAt(
  event: { clientX: number; clientY: number; preventDefault?: () => void },
  entries: MenuEntry[],
): void {
  event.preventDefault?.()
  open({ x: event.clientX, y: event.clientY }, entries)
}

export function openMenuBelow(element: Element, entries: MenuEntry[]): void {
  const rect = element.getBoundingClientRect()
  open({ x: rect.left, y: rect.bottom + 4 }, entries)
}

/** Above a trigger at the bottom right edge – e.g. the floating plus. */
export function openMenuAbove(element: Element, entries: MenuEntry[]): void {
  const rect = element.getBoundingClientRect()
  open({ x: rect.right, y: rect.top - 6, above: true }, entries, 'left')
}

function open(anchor: MenuAnchor, entries: MenuEntry[], side?: Side): void {
  closeMenu()
  if (entries.length === 0) return
  let opened: OpenMenu | null = null
  const release = () => {
    if (current === opened) current = null
  }
  opened = isCompact()
    ? openMenuDialog(entries, release)
    : new PopoverMenu(
        anchor,
        side ?? (anchor.x > window.innerWidth * UNFOLD_LEFT_FROM ? 'left' : 'right'),
        entries,
        release,
      )
  current = opened
}
