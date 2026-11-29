import { FOLDER_COLORS, FOLDER_ICONS } from '../lib/colors'
import { LivewireEvent, dispatchLivewire } from '../lib/events'
import { count, t } from '../lib/i18n'
import type { LivewireComponent } from '../types/livewire'
import { confirmAudience } from './audience'
import { confirmDialog } from './dialog'
import type { MenuEntry } from './menu'
import { labelPrompt, saveAsTemplate } from './menu-actions'
import { offlineEntry, showPermitted, type Anchor } from './menus-shared'
import { buildMoveEntries, descendantIds, folderTree } from './move-menu'

export interface FolderInfo {
  id: string
  name: string
  parentId: string | null
  icon: string
  color: string
  topLevel: boolean
  /** False for a folder shared only for reading. */
  writable: boolean
  /** May this account decide who sees it (top-level, own folder)? */
  canShare: boolean
}

function folderTrashText(total: number): string {
  if (total === 0) {
    return t('Der Ordner wandert samt Unterordnern in den Papierkorb und lässt sich von dort zurückholen.')
  }
  return count(
    total,
    'Der Ordner wandert samt Unterordnern und :count Notiz in den Papierkorb und lässt sich von dort zurückholen.',
    'Der Ordner wandert samt Unterordnern und :count Notizen in den Papierkorb und lässt sich von dort zurückholen.',
  )
}

export function folderMenu(wire: LivewireComponent, anchor: Anchor, folder: FolderInfo): void {
  const entries: MenuEntry[] = [
    { type: 'item', label: t('Umbenennen'), icon: 'note', onSelect: () => void wire.call('startRename', folder.id) },
    {
      type: 'item',
      label: t('Unterordner anlegen'),
      icon: 'newFolder',
      onSelect: () => void wire.call('addFolder', folder.id),
    },
    {
      type: 'item',
      label: t('Neue Notiz'),
      icon: 'newNote',
      onSelect: () => dispatchLivewire(LivewireEvent.createNote, { folderId: folder.id }),
    },
    { type: 'separator' },
    {
      type: 'submenu',
      label: t('Verschieben nach'),
      icon: 'move',
      entries: () =>
        buildMoveEntries({
          currentId: folder.parentId,
          forbidden: new Set([folder.id, ...descendantIds(folderTree(), folder.id)]),
          onPick: (parentId) =>
            void confirmAudience({ kind: 'folder', name: folder.name }, [folder.id], parentId).then(
              (ok) => ok && wire.call('moveFolder', folder.id, parentId),
            ),
        }),
    },
    offlineEntry('folder', folder.id, folder.name),
    {
      type: 'item',
      label: t('Als Vorlage sichern …'),
      icon: 'template',
      onSelect: () =>
        void saveAsTemplate((name, replace) => wire.call('saveFolderAsTemplate', folder.id, name, replace), {
          value: folder.name,
          text: t('Der Ordner wird mit Unterordnern und Notizen zur Vorlage – zum Beispiel für jedes neue Projekt.'),
        }),
    },
    ...(folder.canShare
      ? [
          {
            type: 'item',
            label: t('Freigabe …'),
            icon: 'people',
            onSelect: () => dispatchLivewire(LivewireEvent.openSharing, { id: folder.id }),
          } satisfies MenuEntry,
        ]
      : []),
    { type: 'separator' },
    { type: 'title', label: t('Symbol') },
    {
      type: 'icons',
      options: FOLDER_ICONS.map((entry) => ({ id: entry.id, label: entry.label })),
      current: folder.icon,
      onSelect: (icon) => void wire.call('setIcon', folder.id, icon),
    },
  ]
  if (folder.topLevel) {
    entries.push(
      { type: 'separator' },
      { type: 'title', label: t('Farbe') },
      {
        type: 'colors',
        options: FOLDER_COLORS.map((color) => ({ id: color.id, label: color.label, value: color.value })),
        current: folder.color,
        onSelect: (color) => void wire.call('setColor', folder.id, color),
      },
    )
  }
  entries.push(
    { type: 'separator' },
    {
      type: 'item',
      label: t('In den Papierkorb'),
      icon: 'trash',
      danger: true,
      onSelect: async () => {
        const notes = Number(await wire.call('folderNoteCount', folder.id)) || 0
        const confirmed = await confirmDialog({
          title: t('„:name“ in den Papierkorb?', { name: folder.name }),
          text: folderTrashText(notes),
          confirmLabel: t('In den Papierkorb'),
        })
        if (confirmed) await wire.call('trashFolder', folder.id)
      },
    },
  )
  showPermitted(anchor, entries, folder.writable)
}

export function labelMenu(wire: LivewireComponent, anchor: Anchor, label: { name: string; count: number }): void {
  showPermitted(anchor, [
    {
      type: 'item',
      label: t('Umbenennen'),
      icon: 'note',
      onSelect: async () => {
        const name = await labelPrompt(label.name)
        if (name) await wire.call('renameLabel', label.name, name)
      },
    },
    { type: 'separator' },
    {
      type: 'item',
      label: t('Label löschen'),
      icon: 'trash',
      danger: true,
      onSelect: async () => {
        const confirmed = await confirmDialog({
          title: t('„:name“ löschen?', { name: label.name }),
          text:
            label.count > 0
              ? count(
                  label.count,
                  'Das Label wird von :count Notiz entfernt. Die Notizen bleiben erhalten.',
                  'Das Label wird von :count Notizen entfernt. Die Notizen bleiben erhalten.',
                )
              : t('Das Label wird entfernt.'),
        })
        if (confirmed) await wire.call('deleteLabel', label.name)
      },
    },
  ])
}
