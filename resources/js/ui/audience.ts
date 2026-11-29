/**
 * Moving something out of a restricted folder can hand it to more people:
 * to the top level (everyone sees notes there), into a folder for everyone,
 * or into one shared with others. Before that happens, ask.
 *
 * Who sees a place comes with the folder tree (`audience` on each folder,
 * App\Livewire\Sidebar::flatTree): `all`, or `restricted:<top-level folder>`.
 * The server enforces access either way – this only keeps someone from
 * sharing by accident.
 */
import { t } from '../lib/i18n'
import { confirmDialog } from './dialog'
import { folderTree, type TreeFolder } from './move-menu'

const EVERYONE = 'all'

/** What is being moved, for the question. */
export type MovedThing =
  { kind: 'note'; title: string } | { kind: 'notes'; count: number } | { kind: 'folder'; name: string }

function audienceOf(folders: TreeFolder[], folderId: string | null): string {
  if (folderId === null) return EVERYONE
  return folders.find((folder) => folder.id === folderId)?.audience ?? EVERYONE
}

/** Would the move show it to people who could not see it before? Only leaving a restricted folder counts. */
export function widensAudience(sources: (string | null)[], target: string | null, folders = folderTree()): boolean {
  const to = audienceOf(folders, target)
  return sources.some((source) => {
    const from = audienceOf(folders, source)
    return from !== EVERYONE && from !== to
  })
}

/** The first sentence of the question: what lies where not everyone sees it. */
function subject(moved: MovedThing): string {
  switch (moved.kind) {
    case 'note':
      return t('„:name“ liegt in einem Ordner, den nicht alle sehen.', { name: moved.title })
    case 'notes':
      return moved.count === 1
        ? t('Eine der Notizen liegt in einem Ordner, den nicht alle sehen.')
        : t('Notizen liegen in einem Ordner, den nicht alle sehen.')
    case 'folder':
      return t('„:name“ liegt in einem Ordner, den nicht alle sehen.', { name: moved.name })
  }
}

/**
 * Asks before a move that widens who sees something – true when it may go
 * ahead. `sources`: where each moved item lies now; `target`: where it goes
 * (null: the top level). For folders, the source is the folder itself.
 */
export async function confirmAudience(
  moved: MovedThing,
  sources: (string | null)[],
  target: string | null,
): Promise<boolean> {
  const folders = folderTree()
  // A folder that comes up to the top level keeps who saw it (App\Services\Access\FolderSharing::carryOver).
  if (moved.kind === 'folder' && target === null) return true
  if (!widensAudience(sources, target, folders)) return true
  const to = audienceOf(folders, target)
  const where =
    to === EVERYONE
      ? t('Am neuen Ort sehen es alle auf dieser Instanz.')
      : t('Am neuen Ort sehen es alle, die „:name“ sehen.', {
          name: folders.find((folder) => folder.id === target)?.audienceName ?? '',
        })
  return confirmDialog({
    title: moved.kind === 'folder' ? t('Ordner für andere sichtbar machen?') : t('Für andere sichtbar machen?'),
    text: `${subject(moved)} ${where}`,
    confirmLabel: t('Trotzdem verschieben'),
  })
}

/** Where the listed notes lie – read from their cards in the list (`data-drag`). */
export function foldersOfNotes(ids: string[]): (string | null)[] {
  const wanted = new Set(ids)
  const found: (string | null)[] = []
  document.querySelectorAll<HTMLElement>('[data-drag]').forEach((element) => {
    try {
      const item = JSON.parse(element.dataset.drag ?? '') as { kind?: string; id?: string; parent?: string | null }
      if (item.kind === 'note' && item.id !== undefined && wanted.has(item.id)) found.push(item.parent ?? null)
    } catch {
      // Not a drag source of the list.
    }
  })
  return found
}

/**
 * The same question for a drop: a note onto a folder or the top level, a
 * folder into another or next to one (then into that one's parent).
 */
export function confirmDrop(
  item: { kind: 'note' | 'folder'; id: string; label: string; parent?: string | null },
  zone: string,
  edge: 'before' | 'after' | 'into',
): Promise<boolean> {
  if (zone === 'trash') return Promise.resolve(true)
  const folderId = zone.startsWith('folder:') ? zone.slice('folder:'.length) : null
  if (item.kind === 'note') {
    return confirmAudience({ kind: 'note', title: item.label }, [item.parent ?? null], folderId)
  }
  const target = edge === 'into' ? folderId : (folderTree().find((folder) => folder.id === folderId)?.parentId ?? null)
  return confirmAudience({ kind: 'folder', name: item.label }, [item.id], target)
}
