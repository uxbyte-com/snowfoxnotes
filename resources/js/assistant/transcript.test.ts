import { describe, expect, it } from 'vitest'
import type { ChatEntry, ProposedAction } from './chat-stream'
import { applyChatEvent, decideAllPending, hasPendingAction, pendingCount, withoutEmptyAnswers } from './transcript'

const action = (callId: string, status: ProposedAction['status'] = 'pending'): ProposedAction => ({
  callId,
  title: 'Notiz anlegen',
  status,
})

describe('applyChatEvent', () => {
  it('builds an answer from start, deltas and proposals', () => {
    const entries: ChatEntry[] = []

    applyChatEvent(entries, { type: 'start', id: 'a1' })
    applyChatEvent(entries, { type: 'delta', id: 'a1', text: 'Hal' })
    applyChatEvent(entries, { type: 'delta', id: 'a1', text: 'lo' })
    applyChatEvent(entries, { type: 'proposal', id: 'a1', action: action('c1') })

    expect(entries).toEqual([{ id: 'a1', role: 'assistant', text: 'Hallo', actions: [action('c1')] }])
  })

  it('marks a decided proposal wherever it is', () => {
    const entries: ChatEntry[] = [{ id: 'a1', role: 'assistant', text: '', actions: [action('c1'), action('c2')] }]

    applyChatEvent(entries, { type: 'decided', callId: 'c2', status: 'failed', error: 'Gibt es nicht.' })

    expect(entries[0]?.actions?.[1]).toEqual({ ...action('c2', 'failed'), error: 'Gibt es nicht.' })
    expect(entries[0]?.actions?.[0]?.status).toBe('pending')
  })

  it('reports what the panel has to do besides showing', () => {
    const entries: ChatEntry[] = []

    expect(applyChatEvent(entries, { type: 'changed', notes: ['nt_1'] })).toEqual({ changedNotes: ['nt_1'] })
    expect(applyChatEvent(entries, { type: 'changed' })).toEqual({ changedNotes: [] })
    expect(applyChatEvent(entries, { type: 'await' })).toEqual({ awaiting: true })
    expect(applyChatEvent(entries, { type: 'tool', name: 'readNote' })).toEqual({})
    expect(entries).toEqual([])
  })

  it('shows errors as their own entry', () => {
    const entries: ChatEntry[] = []

    applyChatEvent(entries, { type: 'error', message: 'Mistral bremst gerade.' })

    expect(entries).toMatchObject([{ role: 'error', text: 'Mistral bremst gerade.' }])
  })
})

describe('pending proposals', () => {
  const entries: ChatEntry[] = [
    { id: 'a1', role: 'assistant', text: '', actions: [action('c1'), action('c2', 'applied')] },
    { id: 'a2', role: 'assistant', text: '', actions: [action('c3')] },
  ]

  it('counts and decides only what still waits', () => {
    expect(pendingCount(entries)).toBe(2)
    expect(hasPendingAction(entries)).toBe(true)
    expect(decideAllPending(entries, false)).toEqual({ c1: false, c3: false })
    expect(hasPendingAction([])).toBe(false)
  })
})

describe('withoutEmptyAnswers', () => {
  it('drops empty answer bubbles but keeps cards, questions and errors', () => {
    const entries: ChatEntry[] = [
      { id: 'u1', role: 'user', text: '' },
      { id: 'a1', role: 'assistant', text: '  ', actions: [] },
      { id: 'a2', role: 'assistant', text: '', actions: [action('c1')] },
      { id: 'a3', role: 'assistant', text: 'ok' },
      { id: 'e1', role: 'error', text: '' },
    ]

    expect(withoutEmptyAnswers(entries).map((entry) => entry.id)).toEqual(['u1', 'a2', 'a3', 'e1'])
  })
})
