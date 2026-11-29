import { describe, expect, it } from 'vitest'
import { hasLittleText, isUnreadable, pageText } from './reading'

function item(str: string, hasEOL = false) {
  return { str, hasEOL, dir: 'ltr', transform: [], width: 0, height: 0, fontName: '' }
}

describe('pageText', () => {
  it('keeps the lines of a page', () => {
    expect(pageText([item('Mietvertrag', true), item('Die Kaution'), item(' '), item('beträgt', true)])).toBe(
      'Mietvertrag\nDie Kaution beträgt',
    )
  })

  it('tidies up what a layout leaves behind', () => {
    expect(
      pageText([item('  Eins   zwei ', true), item('', true), item('', true), item('', true), item('drei  ')]),
    ).toBe('Eins zwei\n\ndrei')
  })

  it('is empty for an empty page', () => {
    expect(pageText([])).toBe('')
  })
})

describe('hasLittleText', () => {
  it('sees through a page number or a stamp on a scan', () => {
    expect(hasLittleText('12')).toBe(true)
    expect(hasLittleText('Seite 12 von 340')).toBe(true)
  })

  it('takes a page with a sentence as text', () => {
    expect(hasLittleText('Die Kaution beträgt drei Monatsmieten.')).toBe(false)
  })

  it('does not count white space', () => {
    expect(hasLittleText(' \n '.repeat(40))).toBe(true)
  })
})

describe('isUnreadable', () => {
  it('tells a PDF nobody can open from a dropped connection', () => {
    expect(isUnreadable({ name: 'PasswordException' })).toBe(true)
    expect(isUnreadable({ name: 'InvalidPDFException' })).toBe(true)
    expect(isUnreadable(new TypeError('Failed to fetch'))).toBe(false)
    expect(isUnreadable(null)).toBe(false)
  })
})
