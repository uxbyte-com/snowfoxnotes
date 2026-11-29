/**
 * The folder tree as a nested "move to" menu.
 *
 * The server renders the tree as `data-folder-tree` on the sidebar; it is read
 * only when a menu opens, so the current state always applies.
 */
import { t } from '../lib/i18n'
import { parseDataJson } from '../lib/json'
import type { MenuEntry } from './menu'

export interface TreeFolder {
  id: string
  parentId: string | null
  name: string
  icon: string
  color: string
  /** Shared only for reading – nothing can be moved in. */
  readOnly?: boolean
  /** Who sees what lies here: `all` or `restricted:<top-level folder>` (resources/js/ui/audience.ts). */
  audience?: string
  /** Name of the top-level folder that decides it. */
  audienceName?: string
}

export function folderTree(): TreeFolder[] {
  const holder = document.querySelector<HTMLElement>('[data-folder-tree]')
  return parseDataJson<TreeFolder[]>(holder?.dataset.folderTree, [])
}

/** Children in display order – the server already sends the tree sorted. */
function children(folders: TreeFolder[], parentId: string | null): TreeFolder[] {
  return folders.filter((folder) => folder.parentId === parentId)
}

export function descendantIds(folders: TreeFolder[], id: string): string[] {
  const result: string[] = []
  const queue = [id]
  while (queue.length > 0) {
    const current = queue.shift() as string
    for (const child of children(folders, current)) {
      result.push(child.id)
      queue.push(child.id)
    }
  }
  return result
}

function hasUsableTarget(folders: TreeFolder[], folder: TreeFolder, forbidden: Set<string>): boolean {
  if (!forbidden.has(folder.id)) return true
  return children(folders, folder.id).some((child) => hasUsableTarget(folders, child, forbidden))
}

function isDescendant(folders: TreeFolder[], id: string, ancestorId: string): boolean {
  let current = folders.find((folder) => folder.id === id)
  const seen = new Set<string>()
  while (current?.parentId && !seen.has(current.id)) {
    seen.add(current.id)
    if (current.parentId === ancestorId) return true
    current = folders.find((folder) => folder.id === current?.parentId)
  }
  return false
}

/**
 * Folders with subfolders become submenus whose first entry is the folder
 * itself – so every level stays a valid target.
 *
 * `currentId` gets the check mark; `undefined` means none (several notes from
 * different folders).
 */
export function buildMoveEntries(options: {
  currentId: string | null | undefined
  forbidden?: Set<string>
  onPick: (folderId: string | null) => void
  rootLabel?: string
}): MenuEntry[] {
  const folders = folderTree()
  const { currentId, onPick } = options
  const forbidden = new Set(options.forbidden ?? [])
  for (const folder of folders) if (folder.readOnly === true) forbidden.add(folder.id)

  const entryFor = (folder: TreeFolder): MenuEntry | null => {
    const subfolders = children(folders, folder.id).filter((child) => hasUsableTarget(folders, child, forbidden))
    const selectable = !forbidden.has(folder.id)
    if (subfolders.length === 0) {
      if (!selectable) return null
      return {
        type: 'item',
        label: folder.name,
        icon: folder.icon,
        checked: currentId === folder.id,
        onSelect: () => onPick(folder.id),
      }
    }
    const inner: MenuEntry[] = []
    if (selectable) {
      inner.push(
        {
          type: 'item',
          label: t('Direkt in „:name“', { name: folder.name }),
          icon: folder.icon,
          checked: currentId === folder.id,
          onSelect: () => onPick(folder.id),
        },
        { type: 'separator' },
      )
    }
    for (const child of subfolders) {
      const entry = entryFor(child)
      if (entry) inner.push(entry)
    }
    return {
      type: 'submenu',
      label: folder.name,
      icon: folder.icon,
      checked:
        currentId !== null &&
        currentId !== undefined &&
        (currentId === folder.id || isDescendant(folders, currentId, folder.id)),
      entries: inner,
    }
  }

  const entries: MenuEntry[] = [
    {
      type: 'item',
      label: options.rootLabel ?? t('Oberste Ebene'),
      icon: 'notes',
      checked: currentId === null,
      onSelect: () => onPick(null),
    },
  ]
  const roots = children(folders, null)
    .map((folder) => (hasUsableTarget(folders, folder, forbidden) ? entryFor(folder) : null))
    .filter((entry): entry is MenuEntry => entry !== null)
  if (roots.length > 0) entries.push({ type: 'separator' }, ...roots)
  return entries
}
