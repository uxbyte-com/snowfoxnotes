/**
 * The list in the browser: selection mode for several notes and the menu on
 * empty space; dropping files is in note-list-drop.ts. The server renders what
 * is in the list.
 */
import { Endpoint } from '../lib/endpoints'
import { LivewireEvent, dispatchLivewire } from '../lib/events'
import { count, t } from '../lib/i18n'
import { parseStringList } from '../lib/json'
import { url } from '../lib/urls'
import { offline } from '../offline/store'
import type { AlpineThis } from '../types/alpine'
import { confirmDialog } from '../ui/dialog'
import { openMenuAt, openMenuBelow, type MenuEntry } from '../ui/menu'
import { menus, actions, type NoteInfo } from '../ui/menus'
import { confirmAudience, foldersOfNotes } from '../ui/audience'
import { buildMoveEntries } from '../ui/move-menu'
import { noteListFileDrop, type FileDropMethods } from './note-list-drop'

/** What the server renders on `[data-list-meta]` about the current list. */
interface ListMeta {
  view: string
  creatable: boolean
  ids: string[]
  pinned: string[]
}

type BulkAction = 'move' | 'label' | 'pin' | 'trash' | 'restore' | 'destroy'

const NOTICE_MS = 2200
/** Right clicks on these open their own menu, not the list menu. */
const OWN_MENU = '.note-card, .trashed-folder, .gallery__item, .gallery__file, .inbox__item'

interface NoteListState {
  /** `null` = not in selection mode. */
  selected: string[] | null
  notice: string | null
  noticeTimer: number
  meta: ListMeta
}

interface NoteListMethods {
  init(this: This): void
  destroy(): void
  readMeta(this: This): void
  say(this: This, text: string | null, ms?: number): void
  cardClick(this: This, id: string): void
  cardMenu(this: This, event: MouseEvent, card: NoteInfo): void
  toggleAll(this: This): void
  endSelection(this: This): void
  bulk(this: This, action: BulkAction, argument?: string | null): Promise<void>
  bulkDestroy(this: This): Promise<void>
  bulkMove(this: This, element: Element): void
  bulkLabel(this: This, element: Element): Promise<void>
  allPinned(this: This): boolean
  bulkPin(this: This): void
  bulkExport(this: This, element: Element): void
  bulkOffline(this: This): Promise<void>
  listMenu(this: This, event: MouseEvent): void
}

function sameMeta(a: ListMeta, b: ListMeta): boolean {
  return (
    a.view === b.view &&
    a.creatable === b.creatable &&
    a.ids.join('\n') === b.ids.join('\n') &&
    a.pinned.join('\n') === b.pinned.join('\n')
  )
}

type NoteListComponent = NoteListState & NoteListMethods & FileDropMethods
export type NoteListThis = AlpineThis<NoteListComponent>
type This = NoteListThis

function noteTitle(id: string): string {
  const title = document.querySelector(`[data-note-id="${CSS.escape(id)}"] .note-card__title`)?.textContent?.trim()
  return title || t('Notiz')
}

export function noteList(): NoteListComponent {
  const cleanup: Array<() => void> = []

  return {
    selected: null,
    notice: null,
    noticeTimer: 0,
    meta: { view: 'all', creatable: false, ids: [], pinned: [] },

    init() {
      // The server redraws the list; the key figures live in their own
      // element and are re-read on every change.
      const observer = new MutationObserver(() => this.readMeta())
      observer.observe(this.$el, {
        subtree: true,
        attributes: true,
        attributeFilter: ['data-ids', 'data-view'],
        childList: true,
      })
      this.readMeta()
      const onKey = (event: KeyboardEvent) => {
        if (event.key === 'Escape' && this.selected !== null) this.endSelection()
      }
      window.addEventListener('keydown', onKey)
      cleanup.push(
        () => observer.disconnect(),
        () => window.removeEventListener('keydown', onKey),
      )
    },

    destroy() {
      for (const step of cleanup.splice(0)) step()
    },

    /**
     * Runs on every change below the list – including the ones its own
     * bindings make. So state is only assigned when it really changed:
     * a fresh but equal array would redraw those bindings, which would call
     * this again, without end.
     */
    readMeta() {
      const element = this.$el.querySelector<HTMLElement>('[data-list-meta]')
      if (!element) return
      const meta: ListMeta = {
        view: element.dataset.view ?? 'all',
        creatable: element.dataset.creatable === '1',
        ids: parseStringList(element.dataset.ids),
        pinned: parseStringList(element.dataset.pinned),
      }
      // Switching the view ends the selection.
      if (meta.view !== this.meta.view && this.selected !== null) this.selected = null
      if (!sameMeta(meta, this.meta)) this.meta = meta
      if (this.selected) {
        const kept = this.selected.filter((id) => meta.ids.includes(id))
        if (kept.length !== this.selected.length) this.selected = kept
      }
    },

    say(text, ms = NOTICE_MS) {
      this.notice = text
      window.clearTimeout(this.noticeTimer)
      if (text && ms > 0) this.noticeTimer = window.setTimeout(() => (this.notice = null), ms)
    },

    cardClick(id) {
      if (this.selected === null) {
        void this.$wire.call('open', id)
        return
      }
      this.selected = this.selected.includes(id)
        ? this.selected.filter((entry) => entry !== id)
        : [...this.selected, id]
    },

    cardMenu(event, card) {
      if (this.selected !== null) return
      menus.note(this.$wire, event, card, (id) => (this.selected = [id]))
    },

    toggleAll() {
      this.selected = this.selected?.length === this.meta.ids.length ? [] : [...this.meta.ids]
    },

    endSelection() {
      this.selected = null
    },

    async bulk(action, argument = null) {
      const ids = [...(this.selected ?? [])]
      this.selected = null
      await this.$wire.call('bulk', action, ids, argument)
    },

    async bulkDestroy() {
      const chosen = this.selected?.length ?? 0
      const confirmed = await confirmDialog({
        title: t('Endgültig löschen?'),
        text: count(
          chosen,
          ':count Notiz wird endgültig gelöscht. Das lässt sich nicht rückgängig machen.',
          ':count Notizen werden endgültig gelöscht. Das lässt sich nicht rückgängig machen.',
        ),
        confirmLabel: t('Endgültig löschen'),
      })
      if (confirmed) await this.bulk('destroy')
    },

    bulkMove(element) {
      openMenuBelow(
        element,
        buildMoveEntries({
          currentId: undefined,
          onPick: (folderId) => {
            const ids = this.selected ?? []
            void confirmAudience({ kind: 'notes', count: ids.length }, foldersOfNotes(ids), folderId).then(
              async (ok) => {
                if (ok) await this.bulk('move', folderId)
              },
            )
          },
        }),
      )
    },

    async bulkLabel(element) {
      const result = await this.$wire.call('labelNames')
      const labels = Array.isArray(result) ? result.filter((label): label is string => typeof label === 'string') : []
      const entries: MenuEntry[] =
        labels.length === 0
          ? [{ type: 'title', label: t('Noch keine Labels angelegt') }]
          : [
              { type: 'title', label: t('Label anhängen') },
              ...labels.map<MenuEntry>((label) => ({
                type: 'item',
                label: `#${label}`,
                icon: 'tag',
                onSelect: () => this.bulk('label', label),
              })),
            ]
      openMenuBelow(element, entries)
    },

    allPinned() {
      const chosen = this.selected ?? []
      return chosen.length > 0 && chosen.every((id) => this.meta.pinned.includes(id))
    },

    bulkPin() {
      // When all are pinned the button unpins – otherwise it pins.
      void this.bulk('pin', this.allPinned() ? '0' : '1')
    },

    bulkExport(element) {
      const ids = this.selected ?? []
      openMenuBelow(element, [
        {
          type: 'item',
          label: t('Als Markdown laden'),
          icon: 'download',
          onSelect: () => {
            window.location.assign(url(Endpoint.notesMarkdown(ids)))
            this.selected = null
          },
        },
        {
          type: 'item',
          label: t('Als PDF drucken'),
          icon: 'print',
          onSelect: () => {
            window.open(url(Endpoint.notesPrint(ids)), '_blank')
            this.selected = null
          },
        },
      ])
    },

    async bulkOffline() {
      const ids = this.selected ?? []
      this.selected = null
      for (const id of ids) {
        if (!offline.has('note', id)) await offline.toggle('note', id, noteTitle(id))
      }
      this.say(
        count(ids.length, ':count Notiz liegt jetzt offline bereit', ':count Notizen liegen jetzt offline bereit'),
      )
    },

    listMenu(event) {
      if (event.target instanceof Element && event.target.closest(OWN_MENU)) return
      if (!this.meta.creatable) return
      openMenuAt(event, [
        {
          type: 'item',
          label: t('Neue Notiz'),
          icon: 'newNote',
          onSelect: () => dispatchLivewire(LivewireEvent.createNote),
        },
        { type: 'item', label: t('Neuer Ordner …'), icon: 'newFolder', onSelect: () => actions.newFolder(this.$wire) },
      ])
    },

    ...noteListFileDrop(),
  }
}
