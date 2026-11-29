/**
 * Assistant helpers for a single note: suggest a title, summarize, suggest
 * labels. The answer appears as a suggestion, can be edited and lands in the
 * note only with the button.
 */
import type { AssistMode } from '../../lib/events'
import { dialogFrame, openDialog } from '../../ui/dialog'
import { h, iconElement } from '../../ui/dom'
import { errorMessage } from '../../lib/errors'
import { t } from '../../lib/i18n'

export type { AssistMode }

export interface AssistSuggestion {
  ok: boolean
  text?: string
  labels?: string[]
  error?: string
}

type AssistValue = string | string[]

/** The dialog's texts per mode – in the page language. */
function textsFor(mode: AssistMode): { title: string; action: string; hint: string } {
  switch (mode) {
    case 'title':
      return {
        title: t('Titel vorschlagen'),
        action: t('Übernehmen'),
        hint: t('Ein kurzer Titel, der zum Inhalt passt.'),
      }
    case 'summary':
      return {
        title: t('Zusammenfassen'),
        action: t('Oben einfügen'),
        hint: t('Ein paar Sätze über das, was in der Notiz steht.'),
      }
    case 'labels':
      return {
        title: t('Labels vorschlagen'),
        action: t('Anhängen'),
        hint: t('Vorschläge aus dem Inhalt – Vorhandenes wird bevorzugt.'),
      }
  }
}

export function openAssistDialog(
  mode: AssistMode,
  suggest: () => Promise<AssistSuggestion>,
  apply: (value: AssistValue) => Promise<void>,
): void {
  const texts = textsFor(mode)
  openDialog({
    labelledBy: 'assist-title',
    build: (box, close) => {
      const body = h('div')
      const retry = h('button', { type: 'button', class: 'button' }, t('Noch einmal'))
      const accept = h('button', { type: 'button', class: 'button button--primary', disabled: true }, texts.action)
      let value: AssistValue = mode === 'labels' ? [] : ''

      /** Label chips – all chosen at first; tapping toggles one. */
      const showLabels = (labels: string[]) => {
        let chosen = [...labels]
        value = chosen
        const list = h('div', { class: 'assist__labels' })
        if (labels.length === 0) list.append(h('span', { class: 'assist__empty' }, t('Keine brauchbaren Vorschläge.')))
        for (const label of labels) {
          const chip = h('button', { type: 'button', class: 'assist__label assist__label--on' }, `#${label}`)
          chip.addEventListener('click', () => {
            chosen = chosen.includes(label) ? chosen.filter((entry) => entry !== label) : [...chosen, label]
            value = chosen
            chip.classList.toggle('assist__label--on')
            accept.disabled = chosen.length === 0
          })
          list.append(chip)
        }
        body.replaceChildren(list)
        accept.disabled = labels.length === 0
      }

      /** An editable text suggestion – a line for titles, an area for summaries. */
      const showText = (text: string) => {
        value = text
        const field: HTMLInputElement | HTMLTextAreaElement =
          mode === 'title'
            ? h('input', { class: 'field__input' })
            : h('textarea', { class: 'field__input assist__text', rows: '5' })
        field.value = text
        field.addEventListener('input', () => {
          value = field.value
          accept.disabled = !field.value.trim()
        })
        body.replaceChildren(
          h('label', { class: 'field' }, h('span', { class: 'field__label' }, t('Vorschlag')), field),
        )
        accept.disabled = !text.trim()
        field.focus()
      }

      const run = async () => {
        retry.disabled = true
        accept.disabled = true
        body.replaceChildren(
          h(
            'p',
            { class: 'assist__waiting' },
            h('span', { class: 'spinner spinner--small' }),
            t('Der AI-Assistant denkt nach …'),
          ),
        )
        const result = await suggest().catch((error): AssistSuggestion => ({
          ok: false,
          error: errorMessage(error, String(error)),
        }))
        retry.disabled = false
        if (!result.ok) {
          body.replaceChildren(
            h('p', { class: 'assist__error' }, iconElement('info'), result.error ?? t('Keine Antwort.')),
          )
          return
        }
        if (mode === 'labels') showLabels(result.labels ?? [])
        else showText(result.text ?? '')
      }

      /** One message for failed applies – a second failure replaces it instead of stacking up. */
      const applyError = h('p', { class: 'assist__error' })
      retry.addEventListener('click', () => void run())
      accept.addEventListener('click', () => {
        accept.disabled = true
        apply(value)
          .then(close)
          .catch((error) => {
            accept.disabled = false
            applyError.replaceChildren(iconElement('info'), errorMessage(error, String(error)))
            body.append(applyError)
          })
      })
      dialogFrame(box, {
        title: texts.title,
        titleId: 'assist-title',
        text: texts.hint,
        content: [body],
        actions: [h('button', { type: 'button', class: 'button', onclick: close }, t('Abbrechen')), retry, accept],
      })
      void run()
    },
  })
}
