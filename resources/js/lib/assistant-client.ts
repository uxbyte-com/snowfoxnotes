/**
 * Short jobs for the assistant – via the server, which holds the key. The
 * answer streams as plain text and can be read while it forms.
 */
import { t } from './i18n'
import { Endpoint } from './endpoints'
import { HttpError, readErrorMessage, requestHeaders } from './http'
import { url } from './urls'

export interface ChatMessage {
  role: 'system' | 'user' | 'assistant'
  content: string
}

class AssistantError extends Error {}

/** The server marks an error inside the stream with this prefix on its own line (protocol with AssistantController). */
const STREAM_ERROR_MARKER = '\u0000FEHLER:'

export async function complete(
  messages: ChatMessage[],
  options: { onDelta?: (text: string) => void; signal?: AbortSignal; json?: boolean } = {},
): Promise<string> {
  const response = await fetch(url(Endpoint.assistantQuick), {
    method: 'POST',
    credentials: 'same-origin',
    headers: requestHeaders({ 'Content-Type': 'application/json', Accept: 'text/plain' }),
    body: JSON.stringify({ messages, json: options.json === true }),
    signal: options.signal,
  })
  if (!response.ok || !response.body) {
    const message = await readErrorMessage(
      response,
      t('Der AI-Assistant antwortete mit :status.', { status: response.status }),
    )
    throw new HttpError(message, response.status)
  }
  const reader = response.body.getReader()
  const decoder = new TextDecoder()
  let text = ''
  for (;;) {
    const { value, done } = await reader.read()
    if (done) break
    const piece = decoder.decode(value, { stream: true })
    if (piece.includes(STREAM_ERROR_MARKER)) {
      throw new AssistantError(piece.split(STREAM_ERROR_MARKER)[1]?.trim() || t('Der AI-Assistant brach ab.'))
    }
    text += piece
    options.onDelta?.(piece)
  }
  return text
}
