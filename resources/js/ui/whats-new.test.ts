// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest'

const opened: { titles: string[]; done: () => void }[] = []
vi.mock('./step-dialog', () => ({
  drawing: (body: string) => body,
  openStepDialog: (steps: { title: string }[], options: { onDone: () => void }) =>
    opened.push({ titles: steps.map((step) => step.title), done: options.onDone }),
}))

const { LATEST_NEWS, showWhatsNew } = await import('./whats-new')

describe('whats-new', () => {
  beforeEach(() => {
    opened.length = 0
  })

  it('shows the latest news to an account that has seen none – and remembers it once through', () => {
    const seen = vi.fn()
    expect(showWhatsNew('', () => {}, seen)).toBe(true)
    expect(opened[0]?.titles).toContain('Der AI-Assistant')
    expect(opened[0]?.titles).not.toContain('Der Kalender')

    opened[0]?.done()
    expect(seen).toHaveBeenCalledWith(LATEST_NEWS)
  })

  it('shows nothing once the latest release is seen', () => {
    expect(
      showWhatsNew(
        LATEST_NEWS,
        () => {},
        () => {},
      ),
    ).toBe(false)
    expect(opened).toEqual([])
  })

  it('shows what came after an older release', () => {
    expect(
      showWhatsNew(
        '2000-01-01',
        () => {},
        () => {},
      ),
    ).toBe(true)
    expect(opened[0]?.titles.length).toBeGreaterThan(0)
  })

  it('shows a second release of the same day to whoever saw the first', () => {
    showWhatsNew(
      '2026-11-04',
      () => {},
      () => {},
    )
    expect(opened[0]?.titles.slice(-3)).toEqual(['Zum Aufdecken', 'Vorlagen, neu gemacht', 'Deine KI kennt mehr'])
  })
})
