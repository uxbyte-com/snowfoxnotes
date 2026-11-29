/**
 * Marks the matches inside the open text.
 *
 * The note list says *that* a note contains the term – this says *where*. The
 * extension computes the positions and lays decorations over them; the find
 * bar (find-bar.ts) only reports term and chosen match.
 */
import { Extension } from '@tiptap/core'
import { Plugin, PluginKey } from '@tiptap/pm/state'
import { Decoration, DecorationSet } from '@tiptap/pm/view'
import type { EditorState, Transaction } from '@tiptap/pm/state'
import type { Node as ProseMirrorNode } from '@tiptap/pm/model'
import { findMatches } from '../../lib/search'

/** CSS classes of a match – shared with the server-side highlighter (App\Support\Text\Highlight). */
const MATCH_CLASS = 'match'
const ACTIVE_MATCH_CLASS = 'match match--active'

export interface FindMatch {
  from: number
  to: number
}

/** What the find bar shows: the term, the chosen match and how many there are. */
export interface FindSummary {
  term: string
  index: number
  count: number
}

interface FindPluginState {
  term: string
  index: number
  matches: FindMatch[]
}

interface FindInstruction {
  term?: string
  index?: number
}

export interface FindOptions {
  onStateChange: (state: FindSummary) => void
}

type DispatchingView = { state: EditorState; dispatch: (tr: Transaction) => void }

const findPluginKey = new PluginKey<FindPluginState>('findInNote')

/**
 * The whole text as one string – with a way back to document positions. That
 * way a match can span formatting (bold in the middle of a word).
 */
function textWithPositions(doc: ProseMirrorNode): { text: string; positions: number[] } {
  let text = ''
  const positions: number[] = []
  doc.descendants((node, pos) => {
    if (node.isText && node.text) {
      for (let i = 0; i < node.text.length; i += 1) {
        text += node.text[i]
        positions.push(pos + i)
      }
      return false
    }
    // Separate blocks, otherwise paragraphs would grow into one word.
    if (node.isBlock && text.length > 0 && !text.endsWith('\n')) {
      text += '\n'
      positions.push(pos)
    }
    return true
  })
  return { text, positions }
}

function findInDocument(doc: ProseMirrorNode, term: string): FindMatch[] {
  if (!term.trim()) return []
  const { text, positions } = textWithPositions(doc)
  return findMatches(text, term).flatMap(({ start, end }) => {
    const from = positions[start]
    const last = positions[end - 1]
    return from === undefined || last === undefined ? [] : [{ from, to: last + 1 }]
  })
}

function clampIndex(index: number, count: number): number {
  return Math.min(index, Math.max(0, count - 1))
}

function nextState(tr: Transaction, previous: FindPluginState): FindPluginState {
  const instruction = tr.getMeta(findPluginKey) as FindInstruction | undefined
  if (instruction?.term !== undefined) {
    const matches = findInDocument(tr.doc, instruction.term)
    return { term: instruction.term, index: clampIndex(instruction.index ?? 0, matches.length), matches }
  }
  if (instruction?.index !== undefined && previous.matches.length > 0) {
    const count = previous.matches.length
    return { ...previous, index: ((instruction.index % count) + count) % count }
  }
  if (!tr.docChanged) return previous
  // While typing, positions move – searching again is simpler than mapping.
  const matches = findInDocument(tr.doc, previous.term)
  return { ...previous, matches, index: clampIndex(previous.index, matches.length) }
}

function sameSummary(a: FindPluginState, b: FindPluginState): boolean {
  return a.term === b.term && a.index === b.index && a.matches.length === b.matches.length
}

export const FindInNote = Extension.create<FindOptions>({
  name: 'findInNote',

  addOptions() {
    return { onStateChange: () => undefined }
  },

  addProseMirrorPlugins() {
    const options = this.options
    return [
      new Plugin<FindPluginState>({
        key: findPluginKey,
        state: {
          init: () => ({ term: '', index: 0, matches: [] }),
          apply: nextState,
        },
        view: () => ({
          update(view, previousState: EditorState) {
            const current = findPluginKey.getState(view.state)
            const previous = findPluginKey.getState(previousState)
            if (!current || current === previous || (previous && sameSummary(previous, current))) return
            options.onStateChange({ term: current.term, index: current.index, count: current.matches.length })
          },
        }),
        props: {
          decorations(state) {
            const own = findPluginKey.getState(state)
            if (!own || own.matches.length === 0) return null
            return DecorationSet.create(
              state.doc,
              own.matches.map((match, i) =>
                Decoration.inline(match.from, match.to, { class: i === own.index ? ACTIVE_MATCH_CLASS : MATCH_CLASS }),
              ),
            )
          },
        },
      }),
    ]
  },
})

export function setFindTerm(view: DispatchingView, term: string): void {
  view.dispatch(view.state.tr.setMeta(findPluginKey, { term, index: 0 }))
}

export function stepFind(view: DispatchingView, direction: 1 | -1): void {
  const own = findPluginKey.getState(view.state)
  if (!own || own.matches.length === 0) return
  view.dispatch(view.state.tr.setMeta(findPluginKey, { index: own.index + direction }))
}

/** The currently chosen match – to scroll to. */
export function activeFind(state: EditorState): FindMatch | null {
  const own = findPluginKey.getState(state)
  return own?.matches[own.index] ?? null
}
