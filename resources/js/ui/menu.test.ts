import { describe, expect, it } from 'vitest'
import { readOnlyEntries, type MenuEntry } from './menu'

const noop = (): void => undefined

describe('readOnlyEntries', () => {
  it('keeps only entries flagged read-only and drops titles, separators and choices', () => {
    const entries: MenuEntry[] = [
      { type: 'item', label: 'Anheften', onSelect: noop },
      { type: 'item', label: 'Offline verfügbar', readOnly: true, onSelect: noop },
      { type: 'separator' },
      { type: 'title', label: 'Symbol' },
      { type: 'icons', options: [], current: '', onSelect: noop },
      { type: 'item', label: 'Versionen …', readOnly: true, onSelect: noop },
    ]
    expect(readOnlyEntries(entries).map((entry) => ('label' in entry ? entry.label : entry.type))).toEqual([
      'Offline verfügbar',
      'Versionen …',
    ])
  })

  it('separates a read-only submenu from the entries before it', () => {
    const entries: MenuEntry[] = [
      { type: 'item', label: 'Im Text finden', readOnly: true, onSelect: noop },
      { type: 'submenu', label: 'Sichern', readOnly: true, entries: [] },
    ]
    expect(readOnlyEntries(entries).map((entry) => entry.type)).toEqual(['item', 'separator', 'submenu'])
  })

  it('returns nothing when no entry is read-only', () => {
    expect(readOnlyEntries([{ type: 'item', label: 'Löschen', onSelect: noop }])).toEqual([])
  })
})
