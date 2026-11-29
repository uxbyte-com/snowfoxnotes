// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { widensAudience } from './audience'
import type { TreeFolder } from './move-menu'

const folder = (id: string, audience: string, parentId: string | null = null): TreeFolder => ({
  id,
  parentId,
  name: id,
  icon: 'folder',
  color: '#000',
  audience,
  audienceName: id,
})

const tree = [
  folder('diary', 'restricted:diary'),
  folder('diary-2026', 'restricted:diary', 'diary'),
  folder('family', 'all'),
  folder('project', 'restricted:project'),
]

describe('widensAudience', () => {
  it('asks when a note leaves a restricted folder for the top level or a folder for everyone', () => {
    expect(widensAudience(['diary-2026'], null, tree)).toBe(true)
    expect(widensAudience(['diary'], 'family', tree)).toBe(true)
  })

  it('asks when it goes to a folder shared with other people', () => {
    expect(widensAudience(['diary'], 'project', tree)).toBe(true)
  })

  it('stays quiet within the same restricted folder and for moves out of folders everyone sees', () => {
    expect(widensAudience(['diary'], 'diary-2026', tree)).toBe(false)
    expect(widensAudience(['family'], 'diary', tree)).toBe(false)
    expect(widensAudience([null], 'family', tree)).toBe(false)
  })

  it('asks for a selection as soon as one of the notes would be seen by more people', () => {
    expect(widensAudience(['family', 'diary-2026'], null, tree)).toBe(true)
  })

  it('stays quiet on an instance without restricted folders', () => {
    expect(widensAudience(['family'], null, [folder('family', 'all')])).toBe(false)
  })
})
