/**
 * Context menus of a note: its row in the list and the menu behind the three
 * dots above the editor.
 */
import { t } from '../lib/i18n'
import { Endpoint } from '../lib/endpoints'
import { AppEvent, emit, type AssistMode } from '../lib/events'
import { canUseAi } from '../lib/role'
import { url } from '../lib/urls'
import type { LivewireComponent } from '../types/livewire'
import { saveAsTemplate } from './menu-actions'
import type { MenuEntry } from './menu'
import { confirmDestroy, offlineEntry, showPermitted, type Anchor } from './menus-shared'
import { confirmAudience } from './audience'
import { buildMoveEntries } from './move-menu'

export interface NoteInfo {
  id: string
  pinned: boolean
  deleted: boolean
  folderId: string | null
  title: string
  pdf: boolean
  /** False in a folder shared only for reading – then the reader menu applies. */
  writable?: boolean
}

function assist(mode: AssistMode): void {
  emit(AppEvent.noteAssist, { mode })
}

/** A note in the list. `selectMany` starts the selection mode. */
export function noteMenu(
  wire: LivewireComponent,
  anchor: Anchor,
  note: NoteInfo,
  selectMany?: (id: string) => void,
): void {
  const many: MenuEntry[] = selectMany
    ? [
        {
          type: 'item',
          label: t('Mehrere auswählen'),
          icon: 'check',
          readOnly: true,
          onSelect: () => selectMany(note.id),
        },
      ]
    : []
  if (note.deleted) {
    showPermitted(
      anchor,
      [
        {
          type: 'item',
          label: t('Wiederherstellen'),
          icon: 'restore',
          onSelect: () => void wire.call('restore', note.id),
        },
        ...many,
        { type: 'separator' },
        {
          type: 'item',
          label: t('Endgültig löschen'),
          icon: 'trash',
          danger: true,
          onSelect: async () => {
            if (await confirmDestroy()) await wire.call('destroy', note.id)
          },
        },
      ],
      note.writable !== false,
    )
    return
  }
  showPermitted(
    anchor,
    [
      {
        type: 'item',
        label: note.pinned ? t('Nicht mehr anheften') : t('Anheften'),
        icon: 'pin',
        onSelect: () => void wire.call('togglePin', note.id),
      },
      ...many,
      { type: 'item', label: t('Duplizieren'), icon: 'copy', onSelect: () => void wire.call('duplicate', note.id) },
      offlineEntry('note', note.id, note.title),
      { type: 'separator' },
      {
        type: 'submenu',
        label: t('Verschieben nach'),
        icon: 'move',
        entries: () =>
          buildMoveEntries({
            currentId: note.folderId,
            onPick: (folderId) =>
              void confirmAudience({ kind: 'note', title: note.title }, [note.folderId], folderId).then(
                (ok) => ok && wire.call('move', note.id, folderId),
              ),
          }),
      },
      { type: 'separator' },
      {
        type: 'item',
        label: t('In den Papierkorb'),
        icon: 'trash',
        danger: true,
        onSelect: () => void wire.call('trash', note.id),
      },
    ],
    note.writable !== false,
  )
}

/** The menu behind the three dots above the editor. */
export function editorMenu(wire: LivewireComponent, anchor: Anchor, note: NoteInfo): void {
  if (note.deleted) {
    showPermitted(
      anchor,
      [
        { type: 'item', label: t('Wiederherstellen'), icon: 'restore', onSelect: () => void wire.call('restore') },
        {
          type: 'item',
          label: t('Endgültig löschen'),
          icon: 'trash',
          danger: true,
          onSelect: async () => {
            if (await confirmDestroy()) await wire.call('destroy')
          },
        },
      ],
      note.writable !== false,
    )
    return
  }
  showPermitted(
    anchor,
    [
      {
        type: 'item',
        label: note.pinned ? t('Nicht mehr anheften') : t('Anheften'),
        icon: 'pin',
        onSelect: () => void wire.call('togglePin'),
      },
      offlineEntry('note', note.id, note.title),
      { type: 'separator' },
      {
        type: 'submenu',
        label: t('Verschieben nach'),
        icon: 'move',
        entries: () =>
          buildMoveEntries({
            currentId: note.folderId,
            onPick: (folderId) =>
              void confirmAudience({ kind: 'note', title: note.title }, [note.folderId], folderId).then(
                (ok) => ok && wire.call('move', folderId),
              ),
          }),
      },
      { type: 'separator' },
      ...(note.pdf ? [] : textEntries()),
      {
        type: 'item',
        label: t('Versionen …'),
        icon: 'clock',
        readOnly: true,
        onSelect: () => void wire.call('openVersions'),
      },
      { type: 'item', label: t('Duplizieren'), icon: 'copy', onSelect: () => void wire.call('duplicate') },
      {
        type: 'item',
        label: t('Als Vorlage sichern …'),
        icon: 'template',
        onSelect: () =>
          void saveAsTemplate((name, replace) => wire.call('saveAsTemplate', name, replace), {
            value: note.title,
            text: t(
              'Titel, Inhalt und Labels werden übernommen. Platzhalter wie {{datum}} werden beim Anlegen ersetzt.',
            ),
          }),
      },
      {
        type: 'submenu',
        label: t('Sichern [Export]'),
        icon: 'download',
        readOnly: true,
        entries: [
          {
            type: 'item',
            label: t('Als Markdown laden'),
            icon: 'download',
            onSelect: () => window.location.assign(url(Endpoint.noteMarkdown(note.id))),
          },
          {
            type: 'item',
            label: t('Als PDF drucken'),
            icon: 'print',
            onSelect: () => window.open(url(Endpoint.notesPrint([note.id])), '_blank'),
          },
        ],
      },
      { type: 'separator' },
      {
        type: 'item',
        label: t('In den Papierkorb'),
        icon: 'trash',
        danger: true,
        onSelect: () => void wire.call('trash'),
      },
    ],
    note.writable !== false,
  )
}

/** Find and – for accounts allowed to use it – the assistant; only for text notes. */
function textEntries(): MenuEntry[] {
  const find: MenuEntry = {
    type: 'item',
    label: t('Im Text finden'),
    icon: 'search',
    readOnly: true,
    onSelect: () => emit(AppEvent.editorFind),
  }
  if (!canUseAi()) return [find]
  return [
    find,
    {
      type: 'submenu',
      label: t('AI-Assistant'),
      icon: 'sparkles',
      entries: [
        { type: 'item', label: t('Titel vorschlagen'), icon: 'text', onSelect: () => assist('title') },
        { type: 'item', label: t('Zusammenfassen'), icon: 'note', onSelect: () => assist('summary') },
        { type: 'item', label: t('Labels vorschlagen'), icon: 'tag', onSelect: () => assist('labels') },
      ],
    },
  ]
}
