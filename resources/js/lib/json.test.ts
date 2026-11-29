import { describe, expect, it } from 'vitest'
import { parseDataJson, parseStringList } from './json'

describe('parseDataJson', () => {
  it('parses valid JSON', () => {
    expect(parseDataJson('{"a":1}', {})).toEqual({ a: 1 })
  })

  it('falls back on missing or broken input', () => {
    expect(parseDataJson(undefined, ['x'])).toEqual(['x'])
    expect(parseDataJson('{broken', 7)).toBe(7)
  })
})

describe('parseStringList', () => {
  it('keeps only strings', () => {
    expect(parseStringList('["a", 1, "b", null]')).toEqual(['a', 'b'])
  })

  it('returns an empty list for non-arrays', () => {
    expect(parseStringList('{"a":1}')).toEqual([])
    expect(parseStringList(undefined)).toEqual([])
  })
})
