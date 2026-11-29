/**
 * Picks the day of a task: the usual ones with one tap, any other in the
 * date field. Resolves with `Y-m-d`, with '' to take the day away, or with
 * null when nothing should change.
 */
import { t } from '../../lib/i18n'
import { dialogFrame, openDialog } from '../../ui/dialog'
import { h } from '../../ui/dom'
import { dayLabel, isoDay, quickDays } from '../extensions/date-tokens'

export function openDayDialog(current: string | null): Promise<string | null> {
  return new Promise((resolve) => {
    let result: string | null = null
    openDialog({
      labelledBy: 'day-dialog-title',
      onClose: () => resolve(result),
      build: (box, close) => {
        const choose = (day: string) => {
          result = day
          close()
        }
        const input = h('input', { type: 'date', class: 'field__input', value: current ?? isoDay(0), required: true })
        const quick = h(
          'div',
          { class: 'day-dialog__quick' },
          ...quickDays().map((entry) =>
            h(
              'button',
              {
                type: 'button',
                class: `day-dialog__choice${entry.day === current ? ' day-dialog__choice--on' : ''}`,
                onclick: () => choose(entry.day),
              },
              h('span', { class: 'day-dialog__choice-label' }, entry.label),
              h('span', { class: 'day-dialog__choice-day' }, dayLabel(entry.day)),
            ),
          ),
        )
        const form = h(
          'form',
          {
            onsubmit: (event: Event) => {
              event.preventDefault()
              if (/^\d{4}-\d{2}-\d{2}$/.test(input.value)) choose(input.value)
            },
          },
          quick,
          h('label', { class: 'field' }, h('span', { class: 'field__label' }, t('Anderer Tag')), input),
          h(
            'div',
            { class: 'dialog__actions' },
            current !== null
              ? h(
                  'button',
                  { type: 'button', class: 'button button--danger', onclick: () => choose('') },
                  t('Termin entfernen'),
                )
              : h('button', { type: 'button', class: 'button', onclick: close }, t('Abbrechen')),
            h('button', { type: 'submit', class: 'button button--primary' }, t('Übernehmen')),
          ),
        )
        dialogFrame(box, {
          title: current !== null ? t('Termin ändern') : t('Termin für die Aufgabe'),
          titleId: 'day-dialog-title',
          text: t('An diesem Tag steht die Aufgabe im Kalender.'),
          content: [form],
        })
        box.querySelector<HTMLElement>('.day-dialog__choice')?.focus()
      },
    })
  })
}
