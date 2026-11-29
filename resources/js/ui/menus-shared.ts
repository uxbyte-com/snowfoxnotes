/**
 * What every context menu shares: where it opens, the reader filter, and the
 * entries several menus carry.
 */
import { t } from '../lib/i18n'
import { offline } from '../offline/store'
import { canWrite } from '../lib/role'
import { confirmDialog } from './dialog'
import { openMenuAt, openMenuBelow, readOnlyEntries, type MenuEntry } from './menu'

/** Where a menu opens: below an element or at the pointer. */
export type Anchor = Element | { clientX: number; clientY: number; preventDefault?: () => void }

export function show(anchor: Anchor, entries: MenuEntry[]): void {
  if (anchor instanceof Element) openMenuBelow(anchor, entries)
  else openMenuAt(anchor, entries)
}

/** Shows only the read-only entries to readers – and nothing when none is left. */
/**
 * `writable`: false for a folder shared only for reading – then the same
 * filter applies as for readers (App\Services\Access\FolderAccess decides on the server).
 */
export function showPermitted(anchor: Anchor, entries: MenuEntry[], writable = true): void {
  const visible = canWrite() && writable ? entries : readOnlyEntries(entries)
  if (visible.length > 0) show(anchor, visible)
}

export function offlineEntry(kind: 'note' | 'folder', id: string, name: string): MenuEntry {
  return {
    type: 'item',
    label: t('Offline verfügbar'),
    icon: 'offline',
    readOnly: true,
    // When everything is offline anyway there is nothing to choose.
    checked: offline.everything || offline.has(kind, id),
    disabled: offline.everything,
    onSelect: () => offline.toggle(kind, id, name),
  }
}

export async function confirmDestroy(): Promise<boolean> {
  return confirmDialog({
    title: t('Endgültig löschen?'),
    text: t('Das lässt sich nicht rückgängig machen.'),
    confirmLabel: t('Endgültig löschen'),
  })
}
