import { describe, expect, it } from 'vitest'
import {
  addStroke,
  eraseAt,
  normalizeAnnotations,
  pageKey,
  parsePageKey,
  undoStroke,
  updateComment,
  type Stroke,
} from './annotations'

const stroke = (id: string, points: number[]): Stroke => ({ id, tool: 'pen', color: '#000', width: 0.01, points })

describe('page keys', () => {
  it('round-trips note id and page', () => {
    expect(parsePageKey(pageKey('nt_abc', 12))).toEqual({ noteId: 'nt_abc', page: 12 })
    expect(parsePageKey('nt_abc:0')).toBeNull()
    expect(parsePageKey('nonsense')).toBeNull()
  })
})

describe('strokes', () => {
  it('adds, erases near a point and undoes the last stroke', () => {
    let store = addStroke({}, 'n', 1, stroke('a', [0.1, 0.1, 0.5]), 1)
    store = addStroke(store, 'n', 1, stroke('b', [0.9, 0.9, 0.5]), 2)
    expect(eraseAt(store, 'n', 1, 0.12, 0.1, 0.05)['n:1']?.strokes.map((s) => s.id)).toEqual(['b'])
    expect(eraseAt(store, 'n', 1, 0.5, 0.5, 0.01)).toBe(store)
    expect(undoStroke(store, 'n', 1)['n:1']?.strokes.map((s) => s.id)).toEqual(['a'])
  })
})

describe('comments', () => {
  it('removes a comment when its text is emptied', () => {
    const store = normalizeAnnotations({
      'n:2': { strokes: [], comments: [{ id: 'km_1', x: 0.5, y: 0.5, text: 'Hi' }] },
    })
    expect(updateComment(store, 'n', 2, 'km_1', '  ')['n:2']?.comments).toEqual([])
    expect(updateComment(store, 'n', 2, 'km_1', 'New')['n:2']?.comments[0]?.text).toBe('New')
  })
})

describe('normalizeAnnotations', () => {
  it('drops malformed strokes, comments and keys', () => {
    const store = normalizeAnnotations({
      'n:1': { strokes: [stroke('ok', [0, 0, 0.5]), stroke('bad', [0, 0])], comments: [{ id: 1, text: 'x' }] },
      garbage: { strokes: [] },
    })
    expect(Object.keys(store)).toEqual(['n:1'])
    expect(store['n:1']?.strokes.map((s) => s.id)).toEqual(['ok'])
    expect(store['n:1']?.comments).toEqual([])
  })
})
