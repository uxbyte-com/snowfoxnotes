/**
 * The "Offline verfügbar" overview: what is kept on this device, how much
 * space it takes, and the button to refresh.
 */
import { formatBytes, joinParts } from '../lib/format'
import { count, languageTag, t } from '../lib/i18n'
import { confirmDialog, openDialog } from '../ui/dialog'
import { fill, h, iconElement } from '../ui/dom'
import { offline } from './store'
import type { Mark } from './types'

/** Before switching on: what "everything" would mean. Images and PDFs weigh in. */
export async function confirmEverything(): Promise<boolean> {
  const scope = await offline.scope()
  const parts = scope
    ? [
        t(':notes und :files, zusammen etwa :size.', {
          notes: count(scope.notes, 'Notiz', 'Notizen'),
          files: count(scope.files, 'Datei', 'Dateien'),
          size: formatBytes(scope.bytes),
        }),
        scope.notes > scope.limit
          ? t('Mitgenommen werden die :limit zuletzt geänderten.', { limit: scope.limit })
          : null,
      ]
    : [t('Wie viel das ist, ließ sich gerade nicht ermitteln.')]
  return confirmDialog({
    title: t('Alles offline bereithalten?'),
    text: joinParts(
      [...parts, t('Alle Bilder, Anhänge und PDFs landen auf diesem Gerät, auch alles, was später dazukommt.')],
      ' ',
    ),
    confirmLabel: t('Alles offline'),
    danger: false,
  })
}

export function openOfflineManager(onClose: () => void): void {
  openDialog({
    labelledBy: 'offline-title',
    onClose,
    build: (box, close) => {
      const render = async (): Promise<void> => {
        const usage = (await navigator.storage?.estimate?.().catch(() => null))?.usage
        box.replaceChildren()
        fill(
          box,
          h('h2', { class: 'dialog__title', id: 'offline-title' }, t('Offline verfügbar')),
          h(
            'p',
            { class: 'dialog__text' },
            t(
              'Ohne Verbindung lassen sich diese Notizen lesen und bearbeiten; Änderungen gehen beim nächsten Kontakt hinaus.',
            ),
          ),
          scopeSwitch(rerender),
          markSection(rerender),
          h('p', { class: 'field__hint' }, summary(usage)),
          offline.state.truncated &&
            h('p', { class: 'field__hint' }, t('Nicht alles passt in ein Paket – die ältesten Notizen fehlen.')),
          offline.state.error
            ? h('p', { class: 'dialog__text', style: { color: 'var(--danger)' } }, offline.state.error)
            : null,
          actions(close, rerender),
        )
      }
      const rerender = (): void => void render()
      rerender()
    },
  })
}

/** "Nur Markiertes" / "Alles". */
function scopeSwitch(rerender: () => void): HTMLElement {
  const options = [
    { everything: false, label: t('Nur Markiertes') },
    { everything: true, label: t('Alles') },
  ]
  return h(
    'div',
    { class: 'segmented', role: 'radiogroup', 'aria-label': t('Umfang') },
    ...options.map((option) => {
      const active = offline.everything === option.everything
      return h(
        'button',
        {
          type: 'button',
          role: 'radio',
          class: `segmented__option${active ? ' segmented__option--on' : ''}`,
          'aria-checked': String(active),
          disabled: offline.state.busy,
          onclick: async () => {
            if (option.everything) await offline.askEverything()
            else await offline.setEverything(false)
            rerender()
          },
        },
        option.label,
      )
    }),
  )
}

function markSection(rerender: () => void): HTMLElement {
  if (offline.everything) {
    return h(
      'p',
      { class: 'field__hint' },
      t('Alle Notizen liegen bereit, auch neue. Einzelne Markierungen gelten wieder, sobald das aus ist.'),
    )
  }
  if (offline.state.marks.length === 0) {
    return h(
      'p',
      { class: 'dialog__text' },
      t('Noch nichts markiert. Über das Menü einer Notiz oder eines Ordners lässt sich das ändern.'),
    )
  }
  return h(
    'ul',
    { class: 'versions' },
    ...offline.state.marks.filter((mark) => mark.kind !== 'all').map((mark) => markRow(mark, rerender)),
  )
}

function markRow(mark: Mark, rerender: () => void): HTMLElement {
  return h(
    'li',
    { class: 'versions__item' },
    h(
      'div',
      { class: 'versions__head' },
      iconElement(mark.kind === 'folder' ? 'folder' : 'note'),
      h('span', { class: 'versions__when' }, mark.name),
      h(
        'button',
        {
          type: 'button',
          class: 'icon-button icon-button--quiet',
          title: t('Nicht mehr offline'),
          'aria-label': t('„:name“ nicht mehr offline bereithalten', { name: mark.name }),
          onclick: async () => {
            await offline.remove(mark.key)
            rerender()
          },
        },
        iconElement('close'),
      ),
    ),
  )
}

function summary(usage: number | undefined): string {
  const state = offline.state
  return joinParts([
    count(state.covered.length, ':count Notiz bereit', ':count Notizen bereit'),
    state.lastSync > 0 &&
      t('zuletzt aufgefrischt :when', { when: new Date(state.lastSync).toLocaleString(languageTag()) }),
    state.bytes > 0 && t('Dateien :size', { size: formatBytes(state.bytes) }),
    !!usage && t('belegt :size', { size: formatBytes(usage) }),
    state.pending > 0 && t(':count offline geändert', { count: state.pending }),
  ])
}

function actions(close: () => void, rerender: () => void): HTMLElement {
  const state = offline.state
  return h(
    'div',
    { class: 'dialog__actions' },
    h(
      'button',
      {
        type: 'button',
        class: 'button',
        disabled: state.busy || state.marks.length === 0,
        onclick: async () => {
          await offline.flush()
          await offline.refresh()
          rerender()
        },
      },
      state.busy ? t('Wird aufgefrischt …') : t('Jetzt auffrischen'),
    ),
    h('button', { type: 'button', class: 'button button--primary', onclick: close }, t('Fertig')),
  )
}
