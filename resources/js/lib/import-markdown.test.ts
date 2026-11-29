import { describe, expect, it } from 'vitest'
import { isMarkdownFile, parseMarkdownFile } from './import-markdown'

describe('parseMarkdownFile', () => {
  it('reads the header written by the export', () => {
    const note = parseMarkdownFile(
      '---\ntitle: "Plan"\nlabels: ["arbeit", "wichtig"]\nfolder: "Arbeit / Projekte"\ncreated: "2026-01-02T10:00:00Z"\n---\n\nText',
      'x.md',
    )
    expect(note).toEqual({
      title: 'Plan',
      markdown: 'Text',
      tags: ['arbeit', 'wichtig'],
      folderPath: 'Arbeit / Projekte',
      createdAt: Date.parse('2026-01-02T10:00:00Z'),
      date: null,
    })
  })

  it('takes the calendar day from the header or a daily note’s file name', () => {
    expect(parseMarkdownFile('---\ndate: 2026-11-04\n---\nText', 'x.md').date).toBe('2026-11-04')
    expect(parseMarkdownFile('Text', '2026-11-05.md').date).toBe('2026-11-05')
    expect(parseMarkdownFile('Text', '2026-11-05-alt.md').date).toBeNull()
  })

  it('uses a leading heading as title and removes it from the text', () => {
    expect(parseMarkdownFile('# Einkauf\n\n- Milch', 'liste.md')).toMatchObject({
      title: 'Einkauf',
      markdown: '- Milch',
    })
  })

  it('falls back to the file name', () => {
    expect(parseMarkdownFile('Nur Text', 'Gedanken.markdown').title).toBe('Gedanken')
  })
})

describe('isMarkdownFile', () => {
  it('accepts markdown and plain text', () => {
    expect(isMarkdownFile({ name: 'a.MD' })).toBe(true)
    expect(isMarkdownFile({ name: 'a', type: 'text/plain' })).toBe(true)
    expect(isMarkdownFile({ name: 'a.pdf', type: 'application/pdf' })).toBe(false)
  })
})
