// @vitest-environment happy-dom
import { Editor } from '@tiptap/core'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { dayChoices } from './extensions/day-command'
import { dayLabel, quickDays } from './extensions/date-tokens'
import { contentExtensions } from './extensions/content-extensions'

const answer = vi.hoisted(() => ({ day: null as string | null, asked: [] as (string | null)[] }))
vi.mock('./dialogs/day-dialog', () => ({
  openDayDialog: (current: string | null) => {
    answer.asked.push(current)
    return Promise.resolve(answer.day)
  },
}))

const { dayTokenAt, editTaskDay, writeTaskDay } = await import('./task-days')

const editors: Editor[] = []
function editorWith(html: string): Editor {
  const editor = new Editor({ element: document.createElement('div'), extensions: contentExtensions(), content: html })
  editors.push(editor)
  return editor
}

/** The caret right after `text` in the document. */
function caretAfter(editor: Editor, text: string): void {
  let at = -1
  editor.state.doc.descendants((node, pos) => {
    const index = node.isText ? (node.text ?? '').indexOf(text) : -1
    if (at < 0 && index >= 0) at = pos + index + text.length
  })
  editor.commands.setTextSelection(at)
}

const TASK = '<ul data-type="taskList"><li data-type="taskItem" data-checked="false"><p>TEXT</p></li></ul>'

afterEach(() => {
  editors.splice(0).forEach((editor) => editor.destroy())
  answer.day = null
  answer.asked = []
})

describe('quick days', () => {
  it('offers today, tomorrow, next Monday and a week – each day once', () => {
    const wednesday = new Date(2026, 10, 4, 9)
    expect(quickDays(wednesday).map((entry) => entry.day)).toEqual([
      '2026-11-04',
      '2026-11-05',
      '2026-11-09',
      '2026-11-11',
    ])

    // On a Sunday tomorrow is next Monday; on a Monday next Monday is a week away – the same as "in a week".
    expect(quickDays(new Date(2026, 10, 8)).map((entry) => entry.day)).toEqual([
      '2026-11-08',
      '2026-11-09',
      '2026-11-15',
    ])
    expect(quickDays(new Date(2026, 10, 9)).map((entry) => entry.day)).toEqual([
      '2026-11-09',
      '2026-11-10',
      '2026-11-16',
    ])
  })

  it('names the day with its weekday – the year only when it is another', () => {
    const now = new Date(2026, 10, 4)
    expect(dayLabel('2026-11-12', now)).toBe('Do., 12. Nov.')
    expect(dayLabel('2027-01-05', now)).toContain('2027')
  })

  it('filters by what was typed after ">" and keeps out of the way of a typed date', () => {
    const now = new Date(2026, 10, 4)
    expect(dayChoices('', now).map((choice) => choice.label)).toEqual([
      'Heute',
      'Morgen',
      'Nächster Montag',
      'In einer Woche',
      'Datum wählen …',
    ])
    expect(dayChoices('mor', now).map((choice) => choice.day)).toEqual(['2026-11-05'])
    expect(dayChoices('datum', now).map((choice) => choice.day)).toEqual([null])
    expect(dayChoices('2026-1', now)).toEqual([])
  })
})

describe('the day of a task', () => {
  it('is added at the end of the line, changed in place and taken away with its space', () => {
    const editor = editorWith(TASK.replace('TEXT', 'Angebot schicken'))
    caretAfter(editor, 'Angebot')

    writeTaskDay(editor, '2026-11-12', null)
    expect(editor.state.doc.textContent).toBe('Angebot schicken >2026-11-12')

    const token = dayTokenAt(editor.state, editor.state.selection.from)
    expect(token?.day).toBe('2026-11-12')
    writeTaskDay(editor, '2026-11-20', token)
    expect(editor.state.doc.textContent).toBe('Angebot schicken >2026-11-20')

    writeTaskDay(editor, '', dayTokenAt(editor.state, editor.state.selection.from))
    expect(editor.state.doc.textContent).toBe('Angebot schicken')
  })

  it('finds the day under a click – or else the first of the line', () => {
    const editor = editorWith(TASK.replace('TEXT', 'A >2026-11-12 B >2026-12-01'))
    caretAfter(editor, '>2026-12')
    expect(dayTokenAt(editor.state, editor.state.selection.from)?.day).toBe('2026-12-01')
    caretAfter(editor, 'A')
    expect(dayTokenAt(editor.state, editor.state.selection.from)?.day).toBe('2026-11-12')
  })

  it('makes a plain line a task before it asks for the day', async () => {
    const editor = editorWith('<p>Steuer machen</p>')
    caretAfter(editor, 'Steuer')
    answer.day = '2026-11-30'

    await editTaskDay(editor)
    expect(editor.isActive('taskItem')).toBe(true)
    expect(editor.state.doc.textContent).toBe('Steuer machen >2026-11-30')
    expect(answer.asked).toEqual([null])

    // Asked again, the dialog knows the day; cancelling changes nothing.
    answer.day = null
    await editTaskDay(editor)
    expect(answer.asked).toEqual([null, '2026-11-30'])
    expect(editor.state.doc.textContent).toBe('Steuer machen >2026-11-30')
  })
})
