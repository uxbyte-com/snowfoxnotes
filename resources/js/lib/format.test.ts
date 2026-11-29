import { describe, expect, it } from 'vitest'
import { formatBytes, joinParts } from './format'

describe('formatBytes', () => {
  it('uses kB below one megabyte', () => {
    expect(formatBytes(0)).toBe('0 kB')
    expect(formatBytes(512 * 1024)).toBe('512 kB')
  })

  it('uses a decimal comma for MB and GB', () => {
    expect(formatBytes(3.4 * 1024 * 1024)).toBe('3,4 MB')
    expect(formatBytes(1.25 * 1024 * 1024 * 1024)).toBe('1,25 GB')
  })
})

describe('joinParts', () => {
  it('drops empty parts', () => {
    expect(joinParts(['a', null, false, '', undefined, 'b'])).toBe('a · b')
    expect(joinParts(['a', 'b'], ' ')).toBe('a b')
  })
})
