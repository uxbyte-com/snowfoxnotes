import { describe, expect, it } from 'vitest'
import { foldersWithNotes } from './folder-tree'
import type { OfflineFolder, OfflineNote } from './types'

const folder = (id: string, parentId: string | null): OfflineFolder => ({ id, parentId, name: id, color: '', icon: '' })
const note = (id: string, folderId: string | null): OfflineNote => ({
  id,
  title: id,
  markdown: '',
  tags: [],
  folderId,
  folderPath: '',
  author: '',
  pinned: false,
  revision: 1,
  createdAt: 0,
  updatedAt: 0,
  files: {},
  pdf: null,
})

describe('foldersWithNotes', () => {
  const folders = [folder('a', null), folder('a1', 'a'), folder('b', null), folder('c', null)]

  it('keeps folders with notes and their ancestors, in tree order with depth', () => {
    const rows = foldersWithNotes(folders, [note('n1', 'a1'), note('n2', 'c'), note('n3', 'c')])
    expect(rows.map((row) => [row.id, row.depth, row.count])).toEqual([
      ['a', 0, 0],
      ['a1', 1, 1],
      ['c', 0, 2],
    ])
  })

  it('returns nothing when no note lives in a folder', () => {
    expect(foldersWithNotes(folders, [note('n1', null)])).toEqual([])
  })
})
