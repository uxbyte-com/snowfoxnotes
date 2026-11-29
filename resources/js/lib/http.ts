/**
 * The one way this app talks to its own server outside Livewire.
 *
 * Every request carries the session cookie and the CSRF token; every failure
 * becomes an `HttpError` with the status, so callers can tell "offline"
 * (a `TypeError` from fetch) from "forbidden" or "validation failed".
 */
import { t } from './i18n'
import { csrfToken, url } from './urls'

export class HttpError extends Error {
  constructor(
    message: string,
    public readonly status: number,
  ) {
    super(message)
    this.name = 'HttpError'
  }
}

interface ErrorBody {
  message?: unknown
  error?: unknown
}

/** The server's message for a failed response, or `fallback` when it sent none. */
export async function readErrorMessage(response: Response, fallback: string): Promise<string> {
  const body = (await response.json().catch(() => ({}))) as ErrorBody
  const message = [body.error, body.message].find((value): value is string => typeof value === 'string' && value !== '')
  return message ?? fallback
}

/** Headers every own request needs; `extra` is merged on top. */
export function requestHeaders(extra: Record<string, string> = {}): Record<string, string> {
  return {
    Accept: 'application/json',
    'X-CSRF-TOKEN': csrfToken(),
    'X-Requested-With': 'XMLHttpRequest',
    ...extra,
  }
}

/** The defaults, overridden by whatever the caller passes – in any of the `HeadersInit` shapes. */
function mergeHeaders(defaults: HeadersInit, overrides: HeadersInit | undefined): Headers {
  const headers = new Headers(defaults)
  new Headers(overrides).forEach((value, name) => headers.set(name, value))
  return headers
}

/** Sends a request to `path` (relative to the app root) and returns the parsed JSON. */
async function requestJson<T>(path: string, init: RequestInit = {}): Promise<T> {
  const response = await fetch(url(path), {
    credentials: 'same-origin',
    ...init,
    headers: mergeHeaders(requestHeaders(), init.headers),
  })
  if (!response.ok) {
    throw new HttpError(
      await readErrorMessage(response, t('Der Server antwortete mit :status.', { status: response.status })),
      response.status,
    )
  }
  return (await response.json().catch(() => ({}))) as T
}

export function postJson<T>(path: string, body: unknown): Promise<T> {
  return requestJson<T>(path, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  })
}

/** DELETEs with a JSON body – for what is named by more than an id (a push subscription by its address). */
export function deleteJson<T>(path: string, body: unknown): Promise<T> {
  return requestJson<T>(path, {
    method: 'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  })
}

export function getJson<T>(path: string, init: RequestInit = {}): Promise<T> {
  return requestJson<T>(path, { method: 'GET', ...init })
}
