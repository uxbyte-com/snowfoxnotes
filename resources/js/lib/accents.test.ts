import { describe, expect, it } from 'vitest'
import ICON_COLORS from '../../data/app-icons.json'
import { ACCENTS } from './accents'

describe('accents', () => {
  it('has an app icon for every accent – the icon takes the accent colour', () => {
    expect(ICON_COLORS.map((icon) => icon.id)).toEqual(ACCENTS.map((accent) => accent.id))
  })
})
