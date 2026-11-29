/**
 * The chat as the panel shows it: what each streamed event does to the list
 * of entries. Pure – the panel (components/assistant.ts) does the side
 * effects the returned outcome asks for.
 */
import type { ChatEntry, ChatEvent } from './chat-stream'

/** What the panel has to do after an event besides showing it. */
export interface ChatEventOutcome {
  awaiting?: true
  /** The assistant changed these notes – redraw the columns and the editor. */
  changedNotes?: string[]
}

export function errorEntry(text: string): ChatEntry {
  return { id: `e${Date.now()}`, role: 'error', text }
}

export function hasPendingAction(entries: ChatEntry[]): boolean {
  return pendingCount(entries) > 0
}

export function pendingCount(entries: ChatEntry[]): number {
  return entries.reduce(
    (sum, entry) => sum + (entry.actions?.filter((action) => action.status === 'pending').length ?? 0),
    0,
  )
}

/** The same decision for every proposal still waiting. */
export function decideAllPending(entries: ChatEntry[], accept: boolean): Record<string, boolean> {
  const decisions: Record<string, boolean> = {}
  for (const entry of entries) {
    for (const action of entry.actions ?? []) if (action.status === 'pending') decisions[action.callId] = accept
  }
  return decisions
}

/** Answer bubbles that stayed empty and carry no cards disappear. */
export function withoutEmptyAnswers(entries: ChatEntry[]): ChatEntry[] {
  return entries.filter(
    (entry) => entry.role !== 'assistant' || entry.text.trim() !== '' || (entry.actions?.length ?? 0) > 0,
  )
}

/** Applies one event to `entries` (in place – they are Alpine's reactive list). */
export function applyChatEvent(entries: ChatEntry[], event: ChatEvent): ChatEventOutcome {
  const find = (id: string) => entries.find((entry) => entry.id === id)
  switch (event.type) {
    case 'start':
      entries.push({ id: event.id, role: 'assistant', text: '', actions: [] })
      return {}
    case 'delta': {
      const entry = find(event.id)
      if (entry) entry.text += event.text
      return {}
    }
    case 'proposal':
      find(event.id)?.actions?.push(event.action)
      return {}
    case 'decided':
      for (const entry of entries) {
        const action = entry.actions?.find((candidate) => candidate.callId === event.callId)
        if (action) {
          action.status = event.status
          action.error = event.error
        }
      }
      return {}
    case 'changed':
      return { changedNotes: event.notes ?? [] }
    case 'await':
      return { awaiting: true }
    case 'error':
      entries.push(errorEntry(event.message))
      return {}
    case 'tool':
    case 'done':
      return {}
  }
}
