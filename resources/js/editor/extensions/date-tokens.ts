/**
 * Days in the text: `>2026-11-12` gives a task its day in the calendar
 * (App\Support\Text\DatedTasks). The extension marks them so they stand out,
 * and turns `>heute ` / `>morgen ` (`>today `, `>tomorrow `) into the date
 * while typing. The text stays plain Markdown – nothing else is stored.
 */
import { Extension, InputRule } from '@tiptap/core'
import { Plugin, PluginKey } from '@tiptap/pm/state'
import { Decoration, DecorationSet } from '@tiptap/pm/view'
import type { Node as ProseMirrorNode } from '@tiptap/pm/model'
import { languageTag, t } from '../../lib/i18n'

/** The class of a marked day – a click on it opens the day picker (content-click.ts). */
export const DATE_TOKEN_CLASS = 'date-token'

/** The same pattern as DatedTasks::DAY on the server. */
export const DAY_TOKEN = /(?<![\w>=-])>(\d{4}-\d{2}-\d{2})(?![\w-])/g

/** Words that stand for a day, by how many days from today. */
const RELATIVE_DAYS: Record<string, number> = { heute: 0, today: 0, morgen: 1, tomorrow: 1 }

/** `Y-m-d` of today plus `offset` days, on this device's calendar. */
export function isoDay(offset = 0, from: Date = new Date()): string {
  const day = new Date(from.getFullYear(), from.getMonth(), from.getDate() + offset)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}`
}

/** "Mi., 4. Nov." – in English "Wed, Nov 4"; the year only when it is not this one. */
export function dayLabel(day: string, from: Date = new Date()): string {
  const [year, month, date] = day.split('-').map(Number)
  const value = new Date(year ?? 0, (month ?? 1) - 1, date ?? 1)
  return value.toLocaleDateString(languageTag(), {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    ...(value.getFullYear() !== from.getFullYear() ? { year: 'numeric' } : {}),
  })
}

export interface QuickDay {
  label: string
  day: string
}

/** The days one picks most: today, tomorrow, next Monday, in a week – each once. */
export function quickDays(from: Date = new Date()): QuickDay[] {
  // getDay() counts Sunday as 0; on a Monday "next Monday" is a week away.
  const toMonday = (8 - from.getDay()) % 7 || 7
  const days = [
    { label: t('Heute'), day: isoDay(0, from) },
    { label: t('Morgen'), day: isoDay(1, from) },
    { label: t('Nächster Montag'), day: isoDay(toMonday, from) },
    { label: t('In einer Woche'), day: isoDay(7, from) },
  ]
  return days.filter((entry, index) => days.findIndex((other) => other.day === entry.day) === index)
}

function decorations(doc: ProseMirrorNode): DecorationSet {
  const found: Decoration[] = []
  doc.descendants((node, pos) => {
    if (!node.isText || !node.text || !node.text.includes('>')) return
    if (node.marks.some((mark) => mark.type.name === 'code')) return
    for (const match of node.text.matchAll(DAY_TOKEN)) {
      const from = pos + (match.index ?? 0)
      found.push(Decoration.inline(from, from + match[0].length, { class: DATE_TOKEN_CLASS }))
    }
  })
  return DecorationSet.create(doc, found)
}

const dateTokensKey = new PluginKey<DecorationSet>('dateTokens')

export const DateTokens = Extension.create({
  name: 'dateTokens',

  addInputRules() {
    return [
      new InputRule({
        find: /(?:^|\s)>(heute|morgen|today|tomorrow)\s$/i,
        handler: ({ state, range, match }) => {
          const word = (match[1] ?? '').toLowerCase()
          const offset = RELATIVE_DAYS[word]
          if (offset === undefined) return
          const start = range.from + match[0].indexOf('>')
          state.tr.insertText(`>${isoDay(offset)} `, start, range.to)
        },
      }),
    ]
  },

  addProseMirrorPlugins() {
    return [
      new Plugin<DecorationSet>({
        key: dateTokensKey,
        state: {
          init: (_, state) => decorations(state.doc),
          apply: (tr, previous) => (tr.docChanged ? decorations(tr.doc) : previous),
        },
        props: {
          decorations: (state) => dateTokensKey.getState(state),
        },
      }),
    ]
  },
})
