import { describe, expect, it } from 'vitest'
import { createId } from './id'

describe('createId', () => {
  it('keeps the prefix and always appends six random base36 characters', () => {
    for (let i = 0; i < 200; i++) {
      const id = createId('nt_')
      expect(id).toMatch(/^nt_[0-9a-z]+$/)
      expect(id.length).toBe('nt_'.length + Date.now().toString(36).length + 6)
    }
  })

  it('does not repeat', () => {
    const ids = new Set(Array.from({ length: 500 }, () => createId()))
    expect(ids.size).toBe(500)
  })
})
