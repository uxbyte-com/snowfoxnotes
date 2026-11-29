// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import DE from '../../../templates/de.json'
import EN from '../../../templates/en.json'
import { markdownToHtml } from './index'

/*
 * The templates that ship with the app, as the editor gets them once used:
 * every task a task, every block to reveal a block, every day a day.
 */

interface Row {
  key: string
  markdown?: string
  structure?: { notes: { key: string; markdown: string }[] }
}

/** Each note of a template – placeholders filled the way the server does, near enough. */
function notesOf(rows: Row[]): [string, string][] {
  return rows.flatMap((row) =>
    (row.structure
      ? row.structure.notes.map((note) => [`${row.key}/${note.key}`, note.markdown])
      : [[row.key, row.markdown ?? '']]
    ).map(([name, markdown]): [string, string] => [
      name ?? '',
      (markdown ?? '').replace(/\{\{\s*iso\s*(?:[+-]\s*\d+)?\s*\}\}/g, '2026-11-12').replace(/\{\{[^}]+\}\}/g, 'X'),
    ]),
  )
}

describe.each([
  ['de', DE.templates as Row[]],
  ['en', EN.templates as Row[]],
])('shipped templates (%s)', (_language, rows) => {
  it.each(notesOf(rows))('%s reads as meant in the editor', (_name, markdown) => {
    const doc = new DOMParser().parseFromString(markdownToHtml(markdown), 'text/html')

    const boxes = markdown.match(/^\s*- \[[ x]\] /gm)?.length ?? 0
    expect(doc.querySelectorAll('li[data-type="taskItem"]').length).toBe(boxes)
    expect(doc.body.textContent).not.toMatch(/\[ \]|\[!spoiler\]/)

    const cards = markdown.match(/^(?:> )*> \[!spoiler\]-/gm)?.length ?? 0
    expect(doc.querySelectorAll('details.spoiler').length).toBe(cards)
  })
})
