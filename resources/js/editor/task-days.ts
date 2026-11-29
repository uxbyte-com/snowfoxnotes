/**
 * The day of a task – `>2026-11-12` in its line (extensions/date-tokens.ts).
 * Finding it, setting it, taking it away; and the way the toolbar, the "/"
 * menu and a click on a marked day all go: make the line a task when it is
 * none yet, ask for the day, write it.
 */
import type { Editor } from '@tiptap/core'
import type { EditorState } from '@tiptap/pm/state'
import { openDayDialog } from './dialogs/day-dialog'
import { DAY_TOKEN } from './extensions/date-tokens'

export interface DayToken {
  from: number
  to: number
  day: string
}

function tokensInBlock(state: EditorState, pos: number): DayToken[] {
  const $pos = state.doc.resolve(pos)
  const start = $pos.start()
  const tokens: DayToken[] = []
  $pos.parent.descendants((node, offset) => {
    if (!node.isText || !node.text || node.marks.some((mark) => mark.type.name === 'code')) return
    for (const match of node.text.matchAll(DAY_TOKEN)) {
      const from = start + offset + (match.index ?? 0)
      tokens.push({ from, to: from + match[0].length, day: match[1] ?? '' })
    }
  })
  return tokens
}

/** The day at `pos`, or else the first one of its line. */
export function dayTokenAt(state: EditorState, pos: number): DayToken | null {
  const tokens = tokensInBlock(state, pos)
  return tokens.find((token) => pos >= token.from && pos <= token.to) ?? tokens[0] ?? null
}

export function isInTask(editor: Editor): boolean {
  return editor.isActive('taskItem')
}

/** Writes the day into the line – over the one it has, or at its end. Empty takes it away. */
export function writeTaskDay(editor: Editor, day: string, token: DayToken | null): void {
  const chain = editor.chain().focus()
  if (token && day === '') {
    // The space in front goes along, so no gap stays behind.
    const before = token.from > 0 ? editor.state.doc.textBetween(token.from - 1, token.from) : ''
    chain.deleteRange({ from: before === ' ' ? token.from - 1 : token.from, to: token.to }).run()
    return
  }
  if (day === '') return
  if (token) {
    chain.insertContentAt({ from: token.from, to: token.to }, `>${day}`).run()
    return
  }
  const $from = editor.state.selection.$from
  const end = $from.end()
  const text = $from.parent.textContent
  chain.insertContentAt(end, `${text === '' || text.endsWith(' ') ? '' : ' '}>${day}`).run()
}

/**
 * Asks for the day of the task at the caret (or at `pos`, a click on a marked
 * day) and writes it. A line that is no task yet becomes one first.
 */
export async function editTaskDay(editor: Editor, pos?: number): Promise<void> {
  if (!editor.isEditable) return
  if (pos !== undefined) editor.commands.setTextSelection(pos)
  if (!isInTask(editor)) editor.chain().focus().toggleTaskList().run()
  const token = dayTokenAt(editor.state, editor.state.selection.from)
  const day = await openDayDialog(token?.day ?? null)
  if (day === null) return
  // The dialog took the focus away – the token may have moved meanwhile, so look again.
  writeTaskDay(editor, day, token ? dayTokenAt(editor.state, token.from) : null)
}
