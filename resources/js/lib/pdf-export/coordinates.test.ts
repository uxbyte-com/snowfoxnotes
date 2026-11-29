import { describe, expect, it } from 'vitest'
import { hexToRgb, toPdfCoordinates } from './coordinates'

const box = { x: 10, y: 20, width: 200, height: 100 }

describe('toPdfCoordinates', () => {
  it('maps the displayed top-left to the PDF top-left for upright pages', () => {
    expect(toPdfCoordinates(0, 0, box, 0)).toEqual([10, 120])
    expect(toPdfCoordinates(1, 1, box, 0)).toEqual([210, 20])
  })

  it('honours the page rotation', () => {
    expect(toPdfCoordinates(0, 0, box, 90)).toEqual([10, 20])
    expect(toPdfCoordinates(0, 0, box, 180)).toEqual([210, 20])
    expect(toPdfCoordinates(0, 0, box, 270)).toEqual([210, 120])
    expect(toPdfCoordinates(0, 0, box, -90)).toEqual(toPdfCoordinates(0, 0, box, 270))
  })
})

describe('hexToRgb', () => {
  it('reads short and long hex colors and falls back to black', () => {
    expect(hexToRgb('#fff')).toEqual([1, 1, 1])
    expect(hexToRgb('#ff0000')).toEqual([1, 0, 0])
    expect(hexToRgb('nope')).toEqual([0, 0, 0])
  })
})
