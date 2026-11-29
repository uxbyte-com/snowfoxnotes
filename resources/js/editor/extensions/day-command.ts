/**
 * Typing `>` in a task offers its day: today, tomorrow, next Monday, in a
 * week – or any other from the picker. Only in tasks: elsewhere `>` starts a
 * quote or is just an arrow, and only a task's day reaches the calendar.
 *
 * As with "/" and "@", SuggestMenu renders; the extension only reports its
 * state. What lands in the text is `>Y-m-d` – see date-tokens.ts.
 */
import { Extension, type Range } from '@tiptap/core'
import { PluginKey } from '@tiptap/pm/state'
import Suggestion from '@tiptap/suggestion'
import { t } from '../../lib/i18n'
import { containsFolded } from '../../lib/search'
import { dayLabel, quickDays } from './date-tokens'
import { forwardSuggestionState, type SuggestState } from './suggestion-state'

export interface DayChoice {
  label: string
  hint: string
  /** Null: open the picker. */
  day: string | null
}

export type DayState = SuggestState<DayChoice>

export interface DayOptions {
  onStateChange: (state: DayState | null) => void
  /** Keyboard handling of the menu; true = key consumed. A function – see the note in slash-command.ts. */
  keyHandler: (event: KeyboardEvent) => boolean
  /** "Datum wählen …": asks for the day and writes it at `pos`. */
  onPick: (pos: number) => void
}

const dayPluginKey = new PluginKey('daySuggestion')

/** The choices for what was typed after `>` – none once it reads like a date (`allow` below keeps it closed then, too). */
export function dayChoices(query: string, from: Date = new Date()): DayChoice[] {
  if (/^\d/.test(query)) return []
  const quick = quickDays(from)
    .filter((entry) => containsFolded(entry.label, query))
    .map((entry) => ({ label: entry.label, hint: dayLabel(entry.day, from), day: entry.day }))
  const pick = { label: t('Datum wählen …'), hint: t('Jeden anderen Tag'), day: null }
  return query === '' || containsFolded(pick.label, query) ? [...quick, pick] : quick
}

export const DayCommand = Extension.create<DayOptions>({
  name: 'dayCommand',

  addOptions() {
    return { onStateChange: () => undefined, keyHandler: () => false, onPick: () => undefined }
  },

  addProseMirrorPlugins() {
    const options = this.options
    const editor = this.editor
    return [
      Suggestion<DayChoice>({
        pluginKey: dayPluginKey,
        editor,
        char: '>',
        allowSpaces: false,
        startOfLine: false,
        // After a space or at the start of the line – "a->b" opens nothing.
        allowedPrefixes: [' ', '\n'],
        allow: ({ state, range }) => {
          // A written day (">2026-…") is no suggestion: active, the plugin would wrap it in a decoration of its
          // own the moment the caret lands behind it – and redrawing the text under the caret loses the caret.
          if (/^>\d/.test(state.doc.textBetween(range.from, range.to))) return false
          const $from = state.doc.resolve(range.from)
          for (let depth = $from.depth; depth > 0; depth--) {
            if ($from.node(depth).type.name === 'taskItem') return true
          }
          return false
        },
        items: ({ query }) => dayChoices(query),
        command: ({ range, props }: { range: Range; props: DayChoice }) => {
          editor.chain().focus().deleteRange(range).run()
          if (props.day === null) options.onPick(range.from)
          else editor.chain().focus().insertContent(`>${props.day} `).run()
        },
        render: forwardSuggestionState<DayChoice>(options.onStateChange, options.keyHandler),
      }),
    ]
  },
})
