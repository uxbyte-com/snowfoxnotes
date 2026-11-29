/** Keyboard shortcut overview – opened with ⌘/ and from the settings. */
import { t } from '../lib/i18n'
import { openDialog } from './dialog'
import { h } from './dom'

/** The overview in the page language – built when it opens. */
function groups(): { title: string; rows: [string, string][] }[] {
  return [
    {
      title: t('Überall'),
      rows: [
        ['⌘ N', t('Neue Notiz im aktuellen Ordner')],
        ['⌘ ⇧ F', t('Nur den Text zeigen')],
        ['⌘ /', t('Diese Übersicht')],
        ['Esc', t('Fenster schließen, Auswahl beenden')],
      ],
    },
    {
      title: t('Im Editor'),
      rows: [
        ['⌘ F', t('Im Text finden')],
        [t('Eingabe'), t('Zur nächsten Fundstelle')],
        [t('⇧ Eingabe'), t('Zur vorherigen')],
        ['⌘ ⇧ K', t('Andere Notiz verlinken')],
        ['/', t('Blockauswahl (Überschrift, Liste, Tabelle …)')],
        ['@', t('Jemanden in der Notiz rufen')],
        ['⌘ B / I / U', t('Fett, kursiv, unterstrichen')],
      ],
    },
    {
      title: t('Mit der Maus'),
      rows: [
        [t('Rechtsklick'), t('Menü zu Notiz, Ordner oder Label')],
        [t('Rechtsklick in der Liste'), t('Neue Notiz oder neuer Ordner')],
        [t('Ziehen'), t('Notizen verschieben, Ordner umsortieren')],
        [t('Dateien ins Fenster ziehen'), t('PDF oder Markdown einlesen')],
      ],
    },
  ]
}

export function openShortcuts(): void {
  openDialog({
    labelledBy: 'shortcuts-title',
    build: (box, close) => {
      box.append(
        h('h2', { class: 'dialog__title', id: 'shortcuts-title' }, t('Tastenkürzel')),
        h('p', { class: 'dialog__text' }, t('Auf Windows und Linux steht Strg, wo hier ⌘ steht.')),
        h(
          'div',
          { class: 'shortcuts' },
          ...groups().map((group) =>
            h(
              'section',
              { class: 'shortcuts__group' },
              h('h3', { class: 'shortcuts__title' }, group.title),
              ...group.rows.map(([key, meaning]) =>
                h('p', { class: 'shortcuts__row' }, h('kbd', { class: 'shortcuts__key' }, key), h('span', {}, meaning)),
              ),
            ),
          ),
        ),
        h(
          'div',
          { class: 'dialog__actions' },
          h(
            'button',
            { type: 'button', class: 'button button--primary', autofocus: true, onclick: close },
            t('Alles klar'),
          ),
        ),
      )
    },
  })
}
