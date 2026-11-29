/**
 * Typing `@` at the start of a word shows the accounts of this instance.
 *
 * As with the slash menu, SuggestMenu renders; the extension only reports its
 * state. `allowedPrefixes` makes sure only an `@` after a space or at the start
 * of a line counts: nothing should open inside an email address.
 */
import { Extension, type Range } from '@tiptap/core'
import { PluginKey } from '@tiptap/pm/state'
import Suggestion from '@tiptap/suggestion'
import { t } from '../../lib/i18n'
import { containsFolded } from '../../lib/search'
import { forwardSuggestionState, type SuggestState } from './suggestion-state'

/** An account that can be mentioned. The id is the user's numeric id. */
export interface Account {
  id: number
  name: string
  /** The signed-in account – naming oneself is a reminder in one's own inbox. */
  self?: boolean
}

/** "Dennis (ich)" for oneself, the name for everyone else. */
export function accountLabel(person: Account): string {
  return person.self ? t(':name (ich)', { name: person.name }) : person.name
}

export type MentionState = SuggestState<Account>

export interface MentionOptions {
  onStateChange: (state: MentionState | null) => void
  /** Returns the accounts. A function, not a ref – see the note in slash-command.ts. */
  people: () => Account[]
  /** Keyboard handling of the menu; true = key consumed. */
  keyHandler: (event: KeyboardEvent) => boolean
  /** Called after inserting – that is where the notification goes out. */
  onMention: (person: Account) => void
}

const MAX_SUGGESTIONS = 8

const mentionPluginKey = new PluginKey('mentionSuggestion')

/** Searches the names – ignoring case and accents. */
function findPeople(people: Account[], query: string): Account[] {
  return people.filter((person) => containsFolded(person.name, query)).slice(0, MAX_SUGGESTIONS)
}

export const MentionCommand = Extension.create<MentionOptions>({
  name: 'mentionCommand',

  addOptions() {
    return { onStateChange: () => undefined, people: () => [], keyHandler: () => false, onMention: () => undefined }
  },

  addProseMirrorPlugins() {
    const options = this.options
    const editor = this.editor
    return [
      Suggestion<Account>({
        pluginKey: mentionPluginKey,
        editor,
        char: '@',
        allowSpaces: false,
        startOfLine: false,
        // Only at the start of a word – "mail@example.com" opens nothing.
        allowedPrefixes: [' ', '\n'],
        items: ({ query }) => findPeople(options.people(), query),
        command: ({ range, props }: { range: Range; props: Account }) => {
          editor
            .chain()
            .focus()
            .deleteRange(range)
            .insertContent([
              { type: 'noteMention', attrs: { personId: String(props.id), name: props.name } },
              { type: 'text', text: ' ' },
            ])
            .run()
          options.onMention(props)
        },
        render: forwardSuggestionState<Account>(options.onStateChange, options.keyHandler),
      }),
    ]
  },
})
