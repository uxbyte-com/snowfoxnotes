/**
 * What is dragged and where it may land.
 *
 * Draggable rows carry `data-drag` (JSON: kind, id, label, …); targets carry
 * `data-dnd-zone` (`folder:ID`, `root-notes`, `root-folders`, `trash`).
 * The browser checks roughly, from the attributes, whether a drop fits, so
 * feedback is instant – the server has the final say.
 */

export type DropEdge = 'before' | 'after' | 'into'

export interface DragItem {
  kind: 'note' | 'folder'
  id: string
  label: string
  color?: string
  /** Note: its folder. Folder: its parent folder. */
  parent?: string | null
  deleted?: boolean
}

export interface DropTarget {
  zone: string
  edge: DropEdge
  element: HTMLElement
}

/** The upper/lower part of a row means "before" / "after". */
const EDGE_RATIO = 0.3
const FOLDER_ZONE_PREFIX = 'folder:'

function isDragItem(value: unknown): value is DragItem {
  if (typeof value !== 'object' || value === null) return false
  const item = value as Partial<DragItem>
  return (
    (item.kind === 'note' || item.kind === 'folder') && typeof item.id === 'string' && typeof item.label === 'string'
  )
}

/** The item a row carries in `data-drag`, or null when it is malformed. */
export function parseDragItem(source: HTMLElement): DragItem | null {
  try {
    const value: unknown = JSON.parse(source.dataset.drag ?? '')
    return isDragItem(value) ? value : null
  } catch {
    return null
  }
}

function folderIdOf(zone: string): string | null {
  return zone.startsWith(FOLDER_ZONE_PREFIX) ? zone.slice(FOLDER_ZONE_PREFIX.length) : null
}

/** Rough check in the browser – the server has the final say. */
function resolveEdge(item: DragItem, zoneElement: HTMLElement, edge: DropEdge): DropEdge | null {
  const zone = zoneElement.dataset.dndZone ?? ''
  const folderId = folderIdOf(zone)
  if (item.kind === 'note') {
    if (zone === 'trash') return item.deleted ? null : 'into'
    if (item.deleted) return null
    if (zone === 'root-notes') return item.parent ? 'into' : null
    return folderId !== null && folderId !== item.parent ? 'into' : null
  }
  if (zone === 'root-folders') return item.parent ? 'into' : null
  if (folderId === null || folderId === item.id) return null
  // Not into one of its own descendants.
  const ancestors = (zoneElement.dataset.ancestors ?? '').split(' ')
  if (ancestors.includes(item.id)) return null
  // Already a direct child – "into" would change nothing.
  if (edge === 'into' && item.parent === folderId) return null
  return edge
}

function edgeAt(zoneElement: HTMLElement, y: number): DropEdge {
  const rect = zoneElement.getBoundingClientRect()
  const offset = rect.height === 0 ? 0.5 : (y - rect.top) / rect.height
  if (offset < EDGE_RATIO) return 'before'
  if (offset > 1 - EDGE_RATIO) return 'after'
  return 'into'
}

/** The zone under the pointer and the edge the item would land on – or null when nothing fits there. */
export function findDropTarget(item: DragItem, x: number, y: number): DropTarget | null {
  const zoneElement = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-dnd-zone]')
  if (!zoneElement) return null
  const canUseEdges = item.kind === 'folder' && zoneElement.dataset.dndEdges !== 'into'
  const edge = resolveEdge(item, zoneElement, canUseEdges ? edgeAt(zoneElement, y) : 'into')
  return edge ? { zone: zoneElement.dataset.dndZone ?? '', edge, element: zoneElement } : null
}
