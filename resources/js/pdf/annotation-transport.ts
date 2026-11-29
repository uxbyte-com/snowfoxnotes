/**
 * The two requests behind PDF annotations: fetch all pages of a note, save
 * one page. Everything else (debouncing, retries, local backup) lives in
 * annotation-sync.ts.
 */
import { t } from '../lib/i18n'
import { Endpoint } from '../lib/endpoints'
import { normalizeAnnotations, pageKey, type AnnotationStore, type PageAnnotations } from '../lib/annotations'
import { requestHeaders } from '../lib/http'
import { url } from '../lib/urls'

/** More than this the browser does not take along with `keepalive` (64 KB, with some headroom). */
const KEEPALIVE_LIMIT = 60_000

export interface PagePayload {
  strokes: PageAnnotations['strokes']
  comments: PageAnnotations['comments']
}

/**
 * What goes to the server. Empty comments are not part of it: a comment that
 * was just pinned and has no text yet is not one yet.
 */
export function payloadOf(page: PageAnnotations): PagePayload {
  return { strokes: page.strokes, comments: page.comments.filter((comment) => comment.text.trim() !== '') }
}

export async function fetchAnnotations(noteId: string, signal?: AbortSignal): Promise<AnnotationStore> {
  const response = await fetch(url(Endpoint.annotations(noteId)), {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
    signal,
  })
  if (!response.ok) throw new Error(t('Der Server antwortete mit :status.', { status: response.status }))
  const data = (await response.json()) as { pages?: Record<string, unknown> }
  const raw: Record<string, unknown> = {}
  for (const [page, content] of Object.entries(data.pages ?? {})) raw[pageKey(noteId, Number(page))] = content
  return normalizeAnnotations(raw)
}

/** Saves one page. `keepalive` lets the request outlive the window when leaving the page. */
export async function saveAnnotationPage(
  noteId: string,
  page: number,
  payload: PagePayload,
  keepalive: boolean,
): Promise<void> {
  const body = JSON.stringify(payload)
  const response = await fetch(url(Endpoint.annotationPage(noteId, page)), {
    method: 'POST',
    credentials: 'same-origin',
    keepalive: keepalive && body.length < KEEPALIVE_LIMIT,
    headers: requestHeaders({ 'Content-Type': 'application/json' }),
    body,
  })
  if (!response.ok) throw new Error(saveErrorMessage(response.status))
}

function saveErrorMessage(status: number): string {
  switch (status) {
    case 419:
      return t('Die Sitzung ist abgelaufen – bitte die Seite neu laden.')
    case 413:
      return t('Die Seite trägt zu viele Striche.')
    default:
      return t('Der Server antwortete mit :status.', { status })
  }
}
