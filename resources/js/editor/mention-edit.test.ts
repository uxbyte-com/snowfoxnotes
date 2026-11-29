// @vitest-environment happy-dom
import { Editor } from '@tiptap/core'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { contentExtensions } from './extensions/content-extensions'
import { mentionEntries, removeMention, replaceMention, stillMentioned } from './mention-edit'
import { NoteMention } from './nodes/note-mention'

const UWE = { id: 2, name: 'Uwe' }
const LEA = { id: 3, name: 'Lea' }

const editors: Editor[] = []
const mention = (person: { id: number; name: string }) =>
  `<a data-person="${person.id}" data-name="${person.name}">@${person.name}</a>`

function editorWith(html: string): Editor {
  const editor = new Editor({
    element: document.createElement('div'),
    extensions: [...contentExtensions(), NoteMention],
    content: html,
  })
  editors.push(editor)
  return editor
}

/** Positions of the mention nodes, in document order. */
function mentionPositions(editor: Editor): number[] {
  const found: number[] = []
  editor.state.doc.descendants((node, pos) => {
    if (node.type.name === 'noteMention') found.push(pos)
  })
  return found
}

/** The text as read – mentions as "@Name", without the line breaks between blocks. */
function textOf(editor: Editor): string {
  return editor.getText({ blockSeparator: '' })
}

function editing() {
  return { people: [UWE, LEA], notify: vi.fn(), withdraw: vi.fn() }
}

afterEach(() => editors.splice(0).forEach((editor) => editor.destroy()))

describe('editing a mention', () => {
  it('calls someone else instead – and takes the call back from the one no longer named', () => {
    const editor = editorWith(`<p>Bitte ${mention(UWE)} prüfen</p>`)
    const calls = editing()

    replaceMention(editor, mentionPositions(editor)[0] ?? -1, LEA, calls)
    expect(textOf(editor)).toBe('Bitte @Lea prüfen')
    expect(calls.notify).toHaveBeenCalledWith(LEA)
    expect(calls.withdraw).toHaveBeenCalledWith(2)
  })

  it('keeps the call of someone still named elsewhere in the note', () => {
    const editor = editorWith(`<p>${mention(UWE)} und nochmal ${mention(UWE)}</p>`)
    const calls = editing()

    removeMention(editor, mentionPositions(editor)[0] ?? -1, calls)
    expect(textOf(editor)).toBe(' und nochmal @Uwe')
    expect(stillMentioned(editor.state.doc, '2')).toBe(true)
    expect(calls.withdraw).not.toHaveBeenCalled()

    removeMention(editor, mentionPositions(editor)[0] ?? -1, calls)
    expect(calls.withdraw).toHaveBeenCalledWith(2)
  })

  it('offers the other people and marks the one named now', () => {
    const editor = editorWith(`<p>${mention(UWE)}</p>`)
    const entries = mentionEntries(editor, mentionPositions(editor)[0] ?? -1, editing())

    const people = entries.filter((entry) => entry.type === 'item' && entry.icon === 'person')
    expect(people.map((entry) => entry.type === 'item' && [entry.label, entry.checked])).toEqual([
      ['Uwe', true],
      ['Lea', false],
    ])
    expect(entries.at(-1)).toMatchObject({ label: 'Erwähnung entfernen', danger: true })
    // Anywhere else than on a mention there is nothing to offer.
    expect(mentionEntries(editor, 0, editing())).toEqual([])
  })
})
