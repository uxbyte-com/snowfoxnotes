import { describe, expect, it } from 'vitest'
import { BLOCKS, searchBlocks } from './blocks'

describe('searchBlocks', () => {
  it('returns every block for an empty query', () => {
    expect(searchBlocks(' ')).toBe(BLOCKS)
  })

  it('finds by label and keyword regardless of umlauts and case', () => {
    expect(searchBlocks('uberschrift').map((block) => block.id)).toEqual(['heading1', 'heading2', 'heading3'])
    expect(searchBlocks('TODO').map((block) => block.id)).toEqual(['taskList'])
    expect(searchBlocks('anhangen').map((block) => block.id)).toEqual(['file'])
  })
})
