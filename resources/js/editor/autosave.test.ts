// @vitest-environment happy-dom
import type { Editor } from '@tiptap/core'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createAutosave, type SaveResult } from './autosave'

/** A stand-in for TipTap: only what autosave reads. */
function fakeEditor(): { editor: Editor; type: (text: string) => void } {
  let html = '<p>eins</p>'
  const editor = { isDestroyed: false, getHTML: () => html } as unknown as Editor
  return { editor, type: (text) => (html = `<p>${text}</p>`) }
}

describe('createAutosave', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('saves on the revision the server reported for a new title', async () => {
    const { editor, type } = fakeEditor()
    const save = vi.fn((_markdown: string, base: number): Promise<SaveResult> =>
      Promise.resolve({ revision: base + 1, conflict: false }),
    )
    const autosave = createAutosave({
      editor: () => editor,
      initialMarkdown: 'eins',
      initialRevision: 3,
      editable: true,
      save,
      onBanner: () => undefined,
    })

    autosave.adoptRevision(3, 4)
    type('zwei')
    autosave.schedule()
    await vi.advanceTimersByTimeAsync(400)

    expect(save).toHaveBeenCalledWith('zwei', 4)
    autosave.destroy()
  })

  it('ignores a revision step that does not start where the editor is', () => {
    const { editor } = fakeEditor()
    const autosave = createAutosave({
      editor: () => editor,
      initialMarkdown: 'eins',
      initialRevision: 3,
      editable: true,
      save: vi.fn(),
      onBanner: () => undefined,
    })

    autosave.adoptRevision(5, 6)

    expect(autosave.revision()).toBe(3)
    autosave.destroy()
  })

  it('sends one save at a time, the next on the revision the first returned', async () => {
    const { editor, type } = fakeEditor()
    let finishFirst: (result: SaveResult) => void = () => undefined
    const save = vi
      .fn<(markdown: string, base: number) => Promise<SaveResult>>()
      .mockImplementationOnce(() => new Promise((resolve) => (finishFirst = resolve)))
      .mockImplementation((_markdown, base) => Promise.resolve({ revision: base + 1, conflict: false }))
    const autosave = createAutosave({
      editor: () => editor,
      initialMarkdown: 'eins',
      initialRevision: 1,
      editable: true,
      save,
      onBanner: () => undefined,
    })

    type('zwei')
    autosave.schedule()
    await vi.advanceTimersByTimeAsync(400)
    type('drei')
    autosave.schedule()
    await vi.advanceTimersByTimeAsync(400)
    expect(save).toHaveBeenCalledTimes(1)

    finishFirst({ revision: 2, conflict: false })
    await vi.advanceTimersByTimeAsync(0)

    expect(save).toHaveBeenLastCalledWith('drei', 2)
    expect(autosave.isDirty()).toBe(false)
    autosave.destroy()
  })

  it('resends an emptied note after a failed save', async () => {
    const { editor, type } = fakeEditor()
    const save = vi
      .fn<(markdown: string, base: number) => Promise<SaveResult>>()
      .mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValue({ revision: 2, conflict: false })
    const autosave = createAutosave({
      editor: () => editor,
      initialMarkdown: 'eins',
      initialRevision: 1,
      editable: true,
      save,
      onBanner: () => undefined,
    })

    type('')
    autosave.schedule()
    await vi.advanceTimersByTimeAsync(400)
    await vi.advanceTimersByTimeAsync(4000)

    expect(save).toHaveBeenCalledTimes(2)
    expect(save).toHaveBeenLastCalledWith('', 1)
    autosave.destroy()
  })

  it('still sends the last text when the editor goes away while a save is on its way', async () => {
    const { editor, type } = fakeEditor()
    let finishFirst: (result: SaveResult) => void = () => undefined
    const save = vi
      .fn<(markdown: string, base: number) => Promise<SaveResult>>()
      .mockImplementationOnce(() => new Promise((resolve) => (finishFirst = resolve)))
      .mockImplementation((_markdown, base) => Promise.resolve({ revision: base + 1, conflict: false }))
    const autosave = createAutosave({
      editor: () => editor,
      initialMarkdown: 'eins',
      initialRevision: 1,
      editable: true,
      save,
      onBanner: () => undefined,
    })

    type('zwei')
    autosave.schedule()
    await vi.advanceTimersByTimeAsync(400)
    // The last keystrokes, then a switch to another note before the first save returns.
    type('zwei und drei')
    autosave.destroy()
    ;(editor as unknown as { isDestroyed: boolean }).isDestroyed = true

    finishFirst({ revision: 2, conflict: false })
    await vi.advanceTimersByTimeAsync(0)

    expect(save).toHaveBeenLastCalledWith('zwei und drei', 2)
  })
})
