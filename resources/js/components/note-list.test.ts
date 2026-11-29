// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { noteList } from './note-list'

/** The list root with the element the server renders about the list. */
function listRoot(ids: string[]): HTMLElement {
  const root = document.createElement('div')
  root.innerHTML = `<div hidden data-list-meta data-view="all" data-creatable="1" data-ids='${JSON.stringify(ids)}' data-pinned="[]"></div>`
  return root
}

function component(root: HTMLElement) {
  return Object.assign(noteList(), { $el: root })
}

describe('noteList.readMeta', () => {
  it('reads what the server rendered', () => {
    const list = component(listRoot(['nt_a', 'nt_b']))

    list.readMeta.call(list as never)

    expect(list.meta).toEqual({ view: 'all', creatable: true, ids: ['nt_a', 'nt_b'], pinned: [] })
  })

  // Its own bindings trigger it again – fresh but equal state would loop forever.
  it('keeps meta and selection untouched when nothing changed', () => {
    const list = component(listRoot(['nt_a', 'nt_b']))
    list.readMeta.call(list as never)
    list.selected = ['nt_a']
    const meta = list.meta
    const selected = list.selected

    list.readMeta.call(list as never)

    expect(list.meta).toBe(meta)
    expect(list.selected).toBe(selected)
  })

  it('drops selected notes that left the list', () => {
    const root = listRoot(['nt_a', 'nt_b'])
    const list = component(root)
    list.readMeta.call(list as never)
    list.selected = ['nt_a', 'nt_b']

    root.querySelector<HTMLElement>('[data-list-meta]')?.setAttribute('data-ids', '["nt_b"]')
    list.readMeta.call(list as never)

    expect(list.selected).toEqual(['nt_b'])
  })
})
