import { describe, expect, it } from 'vitest'
import { markerCenterline, penOutline, toPagePixels } from './ink'
import type { Stroke } from './annotations'

const stroke = (points: number[], width = 0.01): Stroke => ({ id: 's', tool: 'pen', color: '#000', width, points })

describe('toPagePixels', () => {
  it('scales normalized coordinates and keeps pressure', () => {
    expect(toPagePixels([0.5, 0.25, 0.8], 200, 400)).toEqual([[100, 100, 0.8]])
  })
})

describe('penOutline', () => {
  it('is empty without points and produces an outline otherwise', () => {
    expect(penOutline(stroke([]), 100, 100, true)).toEqual([])
    expect(penOutline(stroke([0.1, 0.1, 0.5]), 100, 100, true).length).toBeGreaterThan(0)
    const rising = penOutline(
      stroke([0.1, 0.5, 0.1, 0.3, 0.5, 0.5, 0.5, 0.5, 0.9, 0.7, 0.5, 0.95], 0.05),
      1000,
      1000,
      true,
    )
    expect(rising.length).toBeGreaterThan(4)
  })
})

describe('markerCenterline', () => {
  it('starts with the first point and ends with a zero-length segment', () => {
    const line = markerCenterline(stroke([0, 0, 0.5, 1, 1, 0.5]), 10, 10)
    expect(line[0]).toEqual([0, 0])
    expect(line[line.length - 1]).toEqual([10, 10, 10, 10])
  })
})
