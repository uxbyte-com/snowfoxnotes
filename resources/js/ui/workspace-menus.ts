/**
 * Menus of the workspace: creating things ("Neu" in the sidebar, the plus
 * button on phones), list sorting and templates.
 */
import { t } from '../lib/i18n'
import { Selector } from '../lib/dom-contract'
import { AppEvent, LivewireEvent, dispatchLivewire, emit } from '../lib/events'
import { parseDataJson } from '../lib/json'
import type { LivewireComponent } from '../types/livewire'
import { openMenuAbove, openMenuBelow, type MenuEntry } from './menu'
import { actions } from './menu-actions'
import { show, type Anchor } from './menus-shared'
import { buildMoveEntries } from './move-menu'

interface TemplateInfo {
  id: string
  name: string
  /** A folder with notes rather than one note. */
  structure: boolean
}

/** The template gallery – a view of the workspace, across list and editor. */
function openGallery(): void {
  dispatchLivewire(LivewireEvent.selectView, { view: 'templates' })
  emit(AppEvent.drawer, { open: false })
}

function templateItem(wire: LivewireComponent, template: TemplateInfo): MenuEntry {
  return {
    type: 'item',
    label: template.name,
    icon: template.structure ? 'folder' : 'template',
    onSelect: () => void wire.call('fromTemplate', template.id),
  }
}

function readTemplates(anchor: Element): TemplateInfo[] {
  const meta = anchor.closest('.notelist')?.querySelector<HTMLElement>('[data-list-meta]')
  return parseDataJson<TemplateInfo[]>(meta?.dataset.templates, [])
}

/** The list's component and its templates – for menus outside the list. */
function noteListContext(): { wire: LivewireComponent; templates: TemplateInfo[] } | null {
  const meta = document.querySelector<HTMLElement>(Selector.noteListMeta)
  const id = meta?.closest('[wire\\:id]')?.getAttribute('wire:id')
  const wire = id ? window.Livewire?.find(id) : undefined
  return wire ? { wire, templates: parseDataJson<TemplateInfo[]>(meta?.dataset.templates, []) } : null
}

/** "Aus Vorlage" – the templates and the gallery; without any yet, the way to the gallery. */
function fromTemplateEntries(list: { wire: LivewireComponent; templates: TemplateInfo[] } | null): MenuEntry[] {
  if (!list) return []
  if (list.templates.length === 0) {
    return [{ type: 'item', label: t('Vorlagen …'), icon: 'template', onSelect: openGallery }]
  }
  return [
    {
      type: 'submenu',
      label: t('Aus Vorlage'),
      icon: 'template',
      entries: [
        ...list.templates.map<MenuEntry>((template) => templateItem(list.wire, template)),
        { type: 'separator' },
        { type: 'item', label: t('Alle Vorlagen …'), icon: 'gear', onSelect: openGallery },
      ],
    },
  ]
}

function closeDrawer(): void {
  dispatchLivewire(LivewireEvent.drawer, { open: false })
}

/** "Neu" at the top of the sidebar; `wire` is the sidebar. */
export function createMenu(wire: LivewireComponent, anchor: Element): void {
  openMenuBelow(anchor, [
    {
      type: 'item',
      label: t('Notiz'),
      icon: 'newNote',
      onSelect: () => {
        dispatchLivewire(LivewireEvent.createNote)
        closeDrawer()
      },
    },
    {
      type: 'submenu',
      label: t('Notiz in Ordner'),
      icon: 'folder',
      entries: () =>
        buildMoveEntries({
          currentId: undefined,
          onPick: (folderId) => {
            dispatchLivewire(LivewireEvent.createNote, folderId === null ? {} : { folderId })
            closeDrawer()
          },
        }),
    },
    ...fromTemplateEntries(noteListContext()),
    {
      type: 'item',
      label: t('PDF hochladen …'),
      icon: 'upload',
      onSelect: () => {
        closeDrawer()
        emit(AppEvent.pickPdf)
      },
    },
    { type: 'separator' },
    { type: 'item', label: t('Ordner'), icon: 'newFolder', onSelect: () => void wire.call('addFolder') },
    { type: 'item', label: t('Label …'), icon: 'newTag', onSelect: () => void actions.newLabel(wire) },
  ])
}

export function sortMenu(wire: LivewireComponent, anchor: Anchor, current: string): void {
  const orders = [
    ['updated', t('Zuletzt geändert')],
    ['created', t('Erstellt')],
    ['title', t('Titel')],
  ] as const
  show(anchor, [
    { type: 'title', label: t('Sortieren nach') },
    ...orders.map<MenuEntry>(([id, label]) => ({
      type: 'item',
      label,
      checked: current === id,
      onSelect: () => void wire.call('setSort', id),
    })),
  ])
}

export function templatesMenu(wire: LivewireComponent, anchor: Element): void {
  show(anchor, [
    { type: 'title', label: t('Neu aus Vorlage') },
    ...readTemplates(anchor).map<MenuEntry>((template) => templateItem(wire, template)),
    { type: 'separator' },
    { type: 'item', label: t('Vorlagen verwalten …'), icon: 'gear', onSelect: openGallery },
  ])
}

/** The floating plus button on phones. */
export function plusMenu(wire: LivewireComponent, anchor: Element, pickPdf: () => void): void {
  openMenuAbove(anchor, [
    { type: 'title', label: t('Neu') },
    {
      type: 'item',
      label: t('Neue Notiz'),
      icon: 'newNote',
      onSelect: () => dispatchLivewire(LivewireEvent.createNote),
    },
    ...fromTemplateEntries({ wire, templates: readTemplates(anchor) }),
    { type: 'item', label: t('Neuer Ordner …'), icon: 'newFolder', onSelect: () => void actions.newFolder(wire) },
    { type: 'item', label: t('PDF hochladen …'), icon: 'upload', onSelect: pickPdf },
  ])
}
