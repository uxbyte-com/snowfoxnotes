import { describe, expect, it } from 'vitest'
import { containsFolded, findMatches, normalizeForSearch } from './search'
import foldCases from '../../../tests/fixtures/fold-cases.json'

/** Shared with tests/Unit/Text/HighlightTest.php. */
const foldFixture: { cases: { text: string; folded: string; browserFolded?: string }[] } = foldCases

describe('normalizeForSearch', () => {
  it('lowercases and strips accents but keeps ß', () => {
    expect(normalizeForSearch('Möhre Café Straße')).toBe('mohre cafe straße')
  })

  it.each(foldFixture.cases)('folds "$text" like the server does', ({ text, folded, browserFolded }) => {
    expect(normalizeForSearch(text)).toBe(browserFolded ?? folded)
  })
})

describe('findMatches', () => {
  it('maps folded matches back to original positions', () => {
    const text = 'Die Möhre und noch eine MÖHRE'
    expect(findMatches(text, 'mohre').map(({ start, end }) => text.slice(start, end))).toEqual(['Möhre', 'MÖHRE'])
  })

  it('returns nothing for an empty term and respects the limit', () => {
    expect(findMatches('aaa', '  ')).toEqual([])
    expect(findMatches('a a a a', 'a', 2)).toHaveLength(2)
  })
})

describe('containsFolded', () => {
  it('matches folded text and treats an empty term as a match', () => {
    expect(containsFolded('Überschrift', 'uber')).toBe(true)
    expect(containsFolded('Text', '')).toBe(true)
    expect(containsFolded('Text', 'nope')).toBe(false)
  })
})
