import type { OfflineFolder, OfflineNote } from './types'

export interface FolderRow extends OfflineFolder {
  depth: number
  /** Notes directly in this folder. */
  count: number
}

/**
 * Folders that hold offline notes – with their ancestors, so the tree is
 * complete – flattened in display order (the server already sends them
 * sorted).
 */
export function foldersWithNotes(folders: OfflineFolder[], notes: OfflineNote[]): FolderRow[] {
  const byId = new Map(folders.map((folder) => [folder.id, folder]))
  const counts = new Map<string, number>()
  const needed = new Set<string>()
  for (const note of notes) {
    if (!note.folderId) continue
    counts.set(note.folderId, (counts.get(note.folderId) ?? 0) + 1)
    let current = byId.get(note.folderId)
    while (current && !needed.has(current.id)) {
      needed.add(current.id)
      current = current.parentId ? byId.get(current.parentId) : undefined
    }
  }
  const rows: FolderRow[] = []
  const walk = (parentId: string | null, depth: number): void => {
    for (const folder of folders) {
      if (folder.parentId !== parentId || !needed.has(folder.id)) continue
      rows.push({ ...folder, depth, count: counts.get(folder.id) ?? 0 })
      walk(folder.id, depth + 1)
    }
  }
  walk(null, 0)
  return rows
}
