/**
 * Files to the server – images downscaled, everything large in chunks.
 *
 * PHP on shared webspace often accepts only 8 MB per request and nothing can
 * be done about that there. Two-megabyte chunks pass everywhere and are large
 * enough that a gigabyte does not become a thousand requests. An interrupted
 * upload resumes where it stopped – the server says how much it already has.
 */
import { t } from './i18n'
import { Endpoint } from './endpoints'
import { downscaleImage, keepsOriginalEncoding } from './images'
import { getJson, HttpError, postJson, readErrorMessage, requestHeaders } from './http'
import { sleep } from './async'
import { url } from './urls'

const CHUNK = 2 * 1024 * 1024
const MAX_CHUNK_ATTEMPTS = 4

const MAX_FILE_BYTES = 1024 * 1024 * 1024

export type UploadKind = 'attachment' | 'pdf' | 'update' | 'import'

export interface UploadedFile {
  id: string
  kind: string
  name: string
  mime: string
  size: number
  width: number | null
  height: number | null
  url: string
  /** True for a PDF whose text recognition is queued – the caller may start the OCR pump. */
  textPending?: boolean
}

interface ChunkResponse extends Partial<UploadedFile> {
  received: number
  complete: boolean
}

export type Progress = (share: number) => void

/** Uploads a photo in one request, downscaled unless its encoding must be kept. */
export async function uploadImage(file: File): Promise<UploadedFile> {
  const keep = keepsOriginalEncoding(file)
  const scaled = keep ? null : await downscaleImage(file)
  const blob: Blob = scaled?.blob ?? file
  const name = file.name.replace(/\.[^.]+$/, '') + (keep ? file.name.slice(file.name.lastIndexOf('.')) : '.jpg')
  const form = new FormData()
  form.append('file', blob, name)
  form.append('kind', 'image')
  if (scaled) {
    form.append('width', String(scaled.width))
    form.append('height', String(scaled.height))
  }
  const response = await fetch(url(Endpoint.fileStore), {
    method: 'POST',
    credentials: 'same-origin',
    headers: requestHeaders(),
    body: form,
  })
  if (!response.ok) {
    throw new HttpError(await readErrorMessage(response, t('Das Bild ließ sich nicht hochladen.')), response.status)
  }
  return (await response.json()) as UploadedFile
}

export async function uploadFile(
  file: Blob,
  name: string,
  kind: UploadKind,
  onProgress?: Progress,
): Promise<UploadedFile> {
  if (file.size > MAX_FILE_BYTES) throw new Error(t('Die Datei ist zu groß – höchstens 1 GB.'))
  if (file.size === 0) throw new Error(t('Die Datei ist leer.'))
  const started = await postJson<{ id: string }>(Endpoint.fileBegin, {
    kind,
    name: name.slice(0, 200) || t('Datei'),
    mime: file.type || 'application/octet-stream',
    size: file.size,
  })
  let offset = 0
  let last: ChunkResponse | null = null
  let attempts = 0
  while (offset < file.size) {
    const piece = file.slice(offset, Math.min(offset + CHUNK, file.size))
    try {
      const response = await fetch(url(Endpoint.fileChunk(started.id, offset)), {
        method: 'POST',
        credentials: 'same-origin',
        headers: requestHeaders({ 'Content-Type': 'application/octet-stream' }),
        body: piece,
      })
      if (!response.ok)
        throw new HttpError(await readErrorMessage(response, t('Ein Stück kam nicht an.')), response.status)
      last = (await response.json()) as ChunkResponse
      // The server may correct us if the offsets drifted apart.
      offset = last.received
      attempts = 0
      onProgress?.(offset / file.size)
    } catch (error) {
      // Bridge short connection drops, then give up.
      attempts += 1
      if (attempts > MAX_CHUNK_ATTEMPTS) throw error
      await sleep(800 * attempts)
      const status = await getJson<{ received?: number }>(Endpoint.fileStatus(started.id)).catch(() => null)
      if (status?.received !== undefined) offset = status.received
    }
  }
  if (!last?.complete || !last.id) throw new Error(t('Die Datei kam nicht vollständig an.'))
  return last as UploadedFile
}

/** Small attachments in one go, large ones in chunks – the same for the caller. */
export function uploadAttachment(file: File, onProgress?: Progress): Promise<UploadedFile> {
  return uploadFile(file, file.name, 'attachment', onProgress)
}

/** Page count of a PDF – it is opened once with pdf.js for that. */
export async function countPdfPages(file: Blob): Promise<number> {
  try {
    const { pdfjs } = await import('../pdf/pdfjs')
    const lib = await pdfjs()
    const task = lib.getDocument({ data: await file.arrayBuffer() })
    const doc = await task.promise
    const pages = doc.numPages
    await task.destroy()
    return pages
  } catch {
    return 0
  }
}
