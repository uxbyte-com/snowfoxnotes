/**
 * What a menu is made of – the entry types every menu module builds – and the
 * filters on them.
 */

export interface MenuItem {
  type: 'item'
  label: string
  icon?: string
  danger?: boolean
  checked?: boolean
  disabled?: boolean
  /** Changes nothing on the server – stays available for read-only accounts. */
  readOnly?: true
  /** May be async; the menu closes first and does not wait. */
  onSelect: () => void | Promise<void>
}

export interface MenuSubmenu {
  type: 'submenu'
  label: string
  icon?: string
  checked?: boolean
  readOnly?: true
  entries: MenuEntry[] | (() => MenuEntry[])
}

export interface MenuIconChoice {
  type: 'icons'
  options: { id: string; label: string }[]
  current: string
  onSelect: (icon: string) => void
}

export interface MenuColorChoice {
  type: 'colors'
  options: { id: string; label: string; value: string }[]
  current: string
  onSelect: (id: string) => void
}

export type MenuEntry =
  MenuItem | MenuSubmenu | MenuIconChoice | MenuColorChoice | { type: 'separator' } | { type: 'title'; label: string }

/** The entries of a submenu – built lazily when it is a function. */
export function entriesOf(entry: MenuSubmenu): MenuEntry[] {
  return typeof entry.entries === 'function' ? entry.entries() : entry.entries
}

/** Keeps only entries that change nothing – for read-only accounts. Separators are recreated between kept groups. */
export function readOnlyEntries(entries: MenuEntry[]): MenuEntry[] {
  const kept = entries.filter((entry) => (entry.type === 'item' || entry.type === 'submenu') && entry.readOnly === true)
  return kept.flatMap((entry, index) =>
    index > 0 && entry.type === 'submenu' ? [{ type: 'separator' } as const, entry] : [entry],
  )
}
