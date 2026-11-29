import { describe, expect, it } from 'vitest'
import { sendPages } from './pdf-text'

async function* pages(count: number, text = 'Text') {
  for (let page = 1; page <= count; page++) yield await Promise.resolve({ page, text })
}

function server(finished = true) {
  const sent: Record<string, unknown>[] = []
  return {
    sent,
    send: (body: Record<string, unknown>) => {
      sent.push(body)
      return Promise.resolve({ finished: body.last === true && finished })
    },
  }
}

describe('sendPages', () => {
  it('hands in a short PDF at once, with its page count', async () => {
    const { sent, send } = server()

    expect(await sendPages(pages(3), () => 3, send)).toBe(true)

    expect(sent).toHaveLength(1)
    expect(sent[0]).toMatchObject({ total: 3, last: true })
    expect(sent[0]?.pages).toHaveLength(3)
  })

  it('splits a long PDF and names the end only once', async () => {
    const { sent, send } = server()

    await sendPages(pages(45), () => 45, send)

    expect(sent.map((body) => (body.pages as unknown[]).length)).toEqual([20, 20, 5])
    expect(sent.filter((body) => body.last)).toHaveLength(1)
  })

  it('stays within what shared hosting accepts, however dense the pages', async () => {
    const { sent, send } = server()

    await sendPages(pages(3, 'x'.repeat(200_000)), () => 3, send)

    expect(sent.map((body) => (body.pages as unknown[]).length)).toEqual([2, 1])
  })

  it('still closes a PDF where every page is a scan', async () => {
    const { sent, send } = server(false)

    expect(await sendPages(pages(0), () => 12, send)).toBe(false)

    expect(sent).toEqual([{ pages: [], total: 12, last: true }])
  })
})
