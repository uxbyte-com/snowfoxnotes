import { describe, expect, it } from 'vitest'
import { isoDay } from './date-tokens'

describe('isoDay', () => {
  it('counts days on the local calendar – across months and years', () => {
    const evening = new Date(2026, 11, 31, 23, 30)
    expect(isoDay(0, evening)).toBe('2026-12-31')
    expect(isoDay(1, evening)).toBe('2027-01-01')
    expect(isoDay(-31, evening)).toBe('2026-11-30')
  })
})
