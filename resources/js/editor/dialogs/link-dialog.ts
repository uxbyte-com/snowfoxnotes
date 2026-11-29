/**
 * Link a note: search in titles, contents and labels – on the server.
 */
import { t } from '../../lib/i18n'
import { debounce, latest } from '../../lib/async'
import { untitledNote } from '../../lib/markdown'
import { dialogFrame, openDialog } from '../../ui/dialog'
import { h, iconElement } from '../../ui/dom'

export interface LinkTarget {
  id: string
  title: string
  path: string
}

export interface LinkDialogTexts {
  title?: string
  text?: string
}

const SEARCH_DELAY_MS = 180

export function openLinkDialog(
  search: (query: string) => Promise<LinkTarget[]>,
  texts: LinkDialogTexts = {},
): Promise<LinkTarget | null> {
  return new Promise((resolve) => {
    let picked: LinkTarget | null = null
    openDialog({
      labelledBy: 'link-dialog-title',
      onClose: () => resolve(picked),
      build: (box, close) => {
        let results: LinkTarget[] = []
        let index = 0
        let failed = false
        const searches = latest()
        const input = h('input', {
          class: 'search__input',
          type: 'search',
          placeholder: t('Notiz suchen'),
          autofocus: true,
        })
        const list = h('ul', { class: 'link-results', role: 'listbox' })
        const empty = h('p', { class: 'dialog__text', style: { margin: '0 0 16px' } })

        const choose = (target: LinkTarget | undefined) => {
          if (!target) return
          picked = target
          close()
        }

        const emptyText = () => {
          if (failed) return t('Die Suche hat nicht geklappt – bitte noch einmal versuchen.')
          const query = input.value.trim()
          return query ? t('Keine Notiz zu „:query“', { query }) : t('Es gibt noch keine andere Notiz.')
        }

        const resultItem = (target: LinkTarget, position: number) =>
          h(
            'li',
            {},
            h(
              'button',
              {
                type: 'button',
                role: 'option',
                'aria-selected': String(position === index),
                'data-selected': String(position === index),
                class: `link-results__item${position === index ? ' link-results__item--on' : ''}`,
                onmouseenter: () => {
                  index = position
                  render()
                },
                onclick: () => choose(target),
              },
              iconElement('note'),
              h(
                'span',
                { class: 'link-results__text' },
                h('span', { class: 'link-results__title' }, target.title || untitledNote()),
                h('span', { class: 'link-results__hint' }, target.path || t('Oberste Ebene')),
              ),
            ),
          )

        const render = () => {
          empty.hidden = results.length > 0
          empty.textContent = emptyText()
          list.hidden = results.length === 0
          list.replaceChildren(...results.map(resultItem))
          list.querySelector<HTMLElement>('[data-selected="true"]')?.scrollIntoView?.({ block: 'nearest' })
        }

        const load = () => {
          const isCurrent = searches.start()
          search(input.value)
            .then((found) => {
              if (!isCurrent()) return
              failed = false
              results = found
              index = 0
              render()
            })
            .catch(() => {
              if (!isCurrent()) return
              failed = true
              results = []
              render()
            })
        }
        input.addEventListener('input', debounce(load, SEARCH_DELAY_MS))
        input.addEventListener('keydown', (event) => {
          if (results.length === 0) return
          if (event.key === 'ArrowDown') {
            event.preventDefault()
            index = (index + 1) % results.length
            render()
          } else if (event.key === 'ArrowUp') {
            event.preventDefault()
            index = (index - 1 + results.length) % results.length
            render()
          } else if (event.key === 'Enter') {
            event.preventDefault()
            choose(results[index])
          }
        })
        dialogFrame(box, {
          title: texts.title ?? t('Notiz verlinken'),
          titleId: 'link-dialog-title',
          text: texts.text ?? t('Suche in Titeln, Inhalten und Labels.'),
          content: [
            h(
              'div',
              { class: 'search', style: { padding: '0', marginBottom: '12px' } },
              h('div', { class: 'search__field' }, iconElement('search'), input),
            ),
            empty,
            list,
          ],
          actions: [h('button', { type: 'button', class: 'button', onclick: close }, t('Abbrechen'))],
        })
        load()
      },
    })
  })
}
