/**
 * Take the file along – as it came in, or with everything written on it.
 *
 * "With annotations" does not mean an image of the pages but the file itself
 * with the strokes drawn in as vectors and the comments set as PDF notes
 * (lib/pdf-export). It is built here in the browser; nothing goes to the
 * server.
 *
 * The bytes come from the same address as the display. If the file is in the
 * offline cache, the service worker serves it from there.
 */
import { t } from '../lib/i18n'
import type { AnnotationStore } from '../lib/annotations'
import { annotatedExportName, buildAnnotatedPdf, offerPdfDownload } from '../lib/pdf-export'
import { openMenuBelow } from '../ui/menu'
import type { AnnotationSync } from './annotation-sync'
import { setButtonBusy, type StatusBadge } from './status-bar'

async function fetchBytes(address: string): Promise<ArrayBuffer> {
  const response = await fetch(address, { credentials: 'same-origin' })
  if (!response.ok) throw new Error(t('Der Server antwortete mit :status.', { status: response.status }))
  return await response.arrayBuffer()
}

/** The original, byte for byte. */
async function downloadOriginal(address: string, name: string): Promise<void> {
  const data = await fetchBytes(address)
  await offerPdfDownload(new Uint8Array(data), name || t('Dokument.pdf'))
}

/** The PDF with the annotations inside – "… – beschrieben.pdf". */
async function downloadAnnotated(
  address: string,
  name: string,
  annotations: AnnotationStore,
  noteId: string,
): Promise<void> {
  const data = await fetchBytes(address)
  const bytes = await buildAnnotatedPdf(data, annotations, noteId)
  await offerPdfDownload(bytes, annotatedExportName(name))
}

export interface DownloadSource {
  /** Address of the file; `null` when the server does not have it. */
  url: string | null
  name: string
  noteId: string
  annotations: AnnotationSync
}

/** The PDF with the annotations, behind a busy button; failures show as a hint on `badge`. */
export async function downloadWithAnnotations(
  source: DownloadSource,
  button: HTMLButtonElement,
  badge: StatusBadge,
): Promise<void> {
  if (!source.url) return
  setButtonBusy(button, true)
  try {
    await downloadAnnotated(source.url, source.name, source.annotations.all(), source.noteId)
  } catch {
    badge.hint(t('Die Datei ließ sich nicht zusammenstellen.'))
  } finally {
    setButtonBusy(button, false)
  }
}

async function downloadPlain(source: DownloadSource, button: HTMLButtonElement, badge: StatusBadge): Promise<void> {
  if (!source.url) return
  setButtonBusy(button, true)
  try {
    await downloadOriginal(source.url, source.name)
  } catch {
    badge.hint(t('Die Datei ließ sich nicht laden.'))
  } finally {
    setButtonBusy(button, false)
  }
}

/** The menu behind the viewer's download button: the original, or with annotations when there are any. */
export function openDownloadMenu(source: DownloadSource, button: HTMLButtonElement, badge: StatusBadge): void {
  const annotated = source.annotations.hasAnything()
  openMenuBelow(button, [
    { type: 'item', label: t('Original-PDF'), icon: 'pdf', onSelect: () => void downloadPlain(source, button, badge) },
    {
      type: 'item',
      label: annotated ? t('Mit Anmerkungen') : t('Mit Anmerkungen (keine vorhanden)'),
      icon: 'pen',
      disabled: !annotated,
      onSelect: () => void downloadWithAnnotations(source, button, badge),
    },
  ])
}
