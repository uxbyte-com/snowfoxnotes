// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { coveredMarkdown, htmlToMarkdown, markdownToHtml, markdownToPlainText } from './index'

const files = {
  img1: { kind: 'image', width: 640, height: 480 },
  att1: { kind: 'attachment', name: 'Bericht.pdf', size: 2048, mime: 'application/pdf' },
}

const FIXTURE = [
  '# Titel',
  '',
  'Text mit **fett**, *kursiv*, ~~durch~~, ==markiert==, `code` und <u>unterstrichen</u>.',
  '',
  'Verweis auf [[nt_abc|Andere Notiz]] und [[Nur Titel]], [Web](https://example.com).',
  '',
  '- eins',
  '- zwei',
  '',
  '1. erstens',
  '2. zweitens',
  '',
  '- [x] erledigt',
  '- [ ] offen',
  '',
  '> Zitat',
  '',
  '| Kopf | Spalte |',
  '| --- | --- |',
  '| a | **b** |',
  '',
  '```js',
  'const x = 1',
  '```',
  '',
  '```mermaid',
  'graph TD; A-->B',
  '```',
  '',
  '![Foto](bild:img1) ![Weg](bild:gone)',
  '',
  '[Bericht.pdf](datei:att1) [Alt.pdf](datei:missing)',
  '',
  'Hallo [@Mara](person:7)',
  '',
  '---',
].join('\n')

describe('markdownToHtml', () => {
  it('renders the storage format into editor HTML', () => {
    expect(markdownToHtml(FIXTURE, files)).toMatchSnapshot()
  })

  it('returns nothing for blank input', () => {
    expect(markdownToHtml('  \n')).toBe('')
  })

  it('marks links to missing notes only when targets are missing', () => {
    const markdown = '[[nt_abc|Weg]] [[nt_ok|Da]] [[Ohne Ziel]]'
    expect(markdownToHtml(markdown)).not.toContain('data-missing')
    const html = markdownToHtml(markdown, {}, ['nt_abc'])
    expect(html).toContain('data-note-id="nt_abc" data-note-label="Weg" data-missing="true"')
    expect(html).not.toContain('data-note-id="nt_ok" data-note-label="Da" data-missing')
    expect(html).toContain('data-note-id="" data-note-label="Ohne Ziel" data-missing="true"')
  })
})

describe('htmlToMarkdown', () => {
  it('round-trips the storage format', () => {
    expect(htmlToMarkdown(markdownToHtml(FIXTURE, files))).toMatchSnapshot()
  })

  it('round-trips TipTap task lists', () => {
    const html =
      '<ul data-type="taskList"><li data-checked="true"><label><input type="checkbox" checked></label><div><p>fertig</p></div></li><li data-checked="false"><div><p>offen</p></div></li></ul>'
    expect(htmlToMarkdown(html)).toBe('- [x] fertig\n- [ ] offen')
  })

  it('keeps the day of a task as it is – the calendar reads it from there', () => {
    const markdown = '- [ ] Angebot schicken >2026-11-12'
    expect(htmlToMarkdown(markdownToHtml(markdown, files))).toBe(markdown)
  })

  it('keeps empty tasks tasks – templates have them waiting to be filled in', () => {
    const html = markdownToHtml('- [ ] Milch\n- [ ] \n- [x]')
    expect(new DOMParser().parseFromString(html, 'text/html').querySelectorAll('li[data-type="taskItem"]').length).toBe(
      3,
    )
    expect(html).not.toContain('[ ]')
    // As TipTap hands an empty one back: box and an empty paragraph – it stays, and reads as a task again.
    const editor =
      '<ul data-type="taskList"><li data-checked="false"><label><input type="checkbox"></label><div><p>Milch</p></div></li><li data-checked="false"><label><input type="checkbox"></label><div><p></p></div></li></ul>'
    expect(htmlToMarkdown(editor)).toBe('- [ ] Milch\n- [ ]')
  })

  it('treats an empty paragraph as empty', () => {
    expect(htmlToMarkdown('<p></p>')).toBe('')
  })
})

describe('blocks to reveal', () => {
  const card = [
    'Vor',
    '',
    '> [!spoiler]- Hauptstadt von **Australien**?',
    '> Canberra – nicht Sydney.',
    '>',
    '> - [ ] merken >2026-11-12',
    '',
    'Nach',
  ].join('\n')

  it('reads a collapsed callout as the visible line and the hidden part', () => {
    const doc = new DOMParser().parseFromString(markdownToHtml(card), 'text/html')
    const details = doc.querySelector('details.spoiler')
    expect(details?.querySelector(':scope > summary')?.innerHTML).toBe('Hauptstadt von <strong>Australien</strong>?')
    const hidden = details?.querySelector(':scope > div[data-type="detailsContent"]')
    expect(hidden?.querySelector('p')?.textContent).toBe('Canberra – nicht Sydney.')
    expect(hidden?.querySelector('li[data-type="taskItem"]')?.textContent?.trim()).toBe('merken >2026-11-12')
    expect(doc.body.lastElementChild?.textContent).toBe('Nach')
  })

  it('round-trips, nested ones and empty ones too', () => {
    expect(htmlToMarkdown(markdownToHtml(card))).toBe(card)
    const nested = '> [!spoiler]- Außen\n> > [!spoiler]- Innen\n> > Kern'
    expect(htmlToMarkdown(markdownToHtml(nested))).toBe(nested)
    expect(htmlToMarkdown(markdownToHtml('> [!spoiler]- Nur die Frage'))).toBe('> [!spoiler]- Nur die Frage')
    // As the editor hands it over: no line breaks, two blocks in a row – they must stay two.
    const block = (title: string) =>
      `<details class="spoiler"><summary>${title}</summary><div data-type="detailsContent"><p>${title.toLowerCase()}</p></div></details>`
    expect(htmlToMarkdown(`<p>Vor</p>${block('A')}${block('B')}`)).toBe(
      'Vor\n\n> [!spoiler]- A\n> a\n\n> [!spoiler]- B\n> b',
    )
  })

  it('takes any collapsed callout and writes it back as spoiler – open ones stay quotes', () => {
    expect(htmlToMarkdown(markdownToHtml('> [!faq]- Warum?\n> Darum.'))).toBe('> [!spoiler]- Warum?\n> Darum.')
    expect(markdownToHtml('> [!note]+ Offen\n> Text')).not.toContain('<details')
    expect(markdownToHtml('> [!note] Titel')).toContain('<blockquote>')
  })

  it('keeps the answer out of the list preview, but not out of the plain text', () => {
    expect(markdownToPlainText(card)).toBe(
      'Vor Hauptstadt von Australien? Canberra – nicht Sydney. merken >2026-11-12 Nach',
    )
    expect(markdownToPlainText(coveredMarkdown(card))).toBe('Vor Hauptstadt von Australien? Nach')
  })
})

describe('markdownToPlainText', () => {
  it('strips markup for list previews', () => {
    expect(markdownToPlainText(FIXTURE, 1000)).toMatchSnapshot()
  })

  it('truncates with an ellipsis', () => {
    expect(markdownToPlainText('abcdefghij', 4)).toBe('abcd…')
  })
})
