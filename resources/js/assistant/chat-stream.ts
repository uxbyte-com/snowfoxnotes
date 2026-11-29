/**
 * One round with the assistant on the server.
 *
 * The tool loop runs on the server; the answer arrives as newline-delimited
 * JSON (protocol with AssistantController) and is handed to the caller event
 * by event while it is being written.
 */
import { Endpoint } from '../lib/endpoints'
import { readErrorMessage, requestHeaders } from '../lib/http'
import { t } from '../lib/i18n'
import { url } from '../lib/urls'

export type ActionStatus = 'pending' | 'applied' | 'rejected' | 'failed'

/** A change the assistant proposes – it only takes effect once accepted. */
export interface ProposedAction {
  callId: string
  title: string
  detail?: string | null
  preview?: { before: string; after: string } | null
  status: ActionStatus
  error?: string | null
}

export interface ChatEntry {
  id: string
  role: 'user' | 'assistant' | 'error'
  text: string
  actions?: ProposedAction[]
}

export type ChatEvent =
  | { type: 'start'; id: string }
  | { type: 'delta'; id: string; text: string }
  | { type: 'tool'; name: string }
  | { type: 'proposal'; id: string; action: ProposedAction }
  | { type: 'decided'; callId: string; status: ActionStatus; error: string | null }
  | { type: 'changed'; notes?: string[] }
  | { type: 'await' }
  | { type: 'error'; message: string }
  | { type: 'done' }

export interface ChatRequest {
  message?: string
  decisions?: Record<string, boolean>
  noteId: string | null
  page: number | null
}

/** Splits a byte stream into complete, non-empty lines. */
async function* readLines(body: ReadableStream<Uint8Array>): AsyncGenerator<string> {
  const reader = body.getReader()
  const decoder = new TextDecoder()
  let buffer = ''
  for (;;) {
    const { value, done } = await reader.read()
    if (done) break
    buffer += decoder.decode(value, { stream: true })
    let newline = buffer.indexOf('\n')
    while (newline >= 0) {
      const line = buffer.slice(0, newline).trim()
      buffer = buffer.slice(newline + 1)
      if (line) yield line
      newline = buffer.indexOf('\n')
    }
  }
}

/** Sends one round and calls `onEvent` for every event of the answer. */
export async function streamChat(
  request: ChatRequest,
  onEvent: (event: ChatEvent) => void,
  signal: AbortSignal,
): Promise<void> {
  const response = await fetch(url(Endpoint.assistantChat), {
    method: 'POST',
    credentials: 'same-origin',
    headers: requestHeaders({ 'Content-Type': 'application/json', Accept: 'application/x-ndjson' }),
    body: JSON.stringify(request),
    signal,
  })
  if (!response.ok || !response.body) {
    throw new Error(
      await readErrorMessage(response, t('Der Server antwortete mit :status.', { status: response.status })),
    )
  }
  for await (const line of readLines(response.body)) onEvent(JSON.parse(line) as ChatEvent)
}

/** Forgets the conversation on the server. Failures are ignored – the next round starts fresh anyway. */
export async function resetChat(): Promise<void> {
  await fetch(url(Endpoint.assistantChat), {
    method: 'POST',
    credentials: 'same-origin',
    headers: requestHeaders({ 'Content-Type': 'application/json' }),
    body: JSON.stringify({ reset: true }),
  }).catch(() => undefined)
}
