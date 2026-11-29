/**
 * Shrinks photos before upload. Phone photos are several megabytes; a 1600 px
 * edge is plenty for a note and keeps uploads short.
 */
import { t } from './i18n'
const MAX_EDGE = 1600
const QUALITY = 0.82
const MAX_BYTES = 900_000
const MIN_EDGE = 480

export interface ScaledImage {
  blob: Blob
  width: number
  height: number
}

function loadImage(file: Blob): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const address = URL.createObjectURL(file)
    const image = new Image()
    image.onload = () => {
      URL.revokeObjectURL(address)
      resolve(image)
    }
    image.onerror = () => {
      URL.revokeObjectURL(address)
      reject(new Error(t('Das Bild lässt sich nicht lesen.')))
    }
    image.src = address
  })
}

function draw(image: HTMLImageElement, edge: number): Promise<ScaledImage> {
  const scale = Math.min(1, edge / Math.max(image.naturalWidth, image.naturalHeight))
  const width = Math.max(1, Math.round(image.naturalWidth * scale))
  const height = Math.max(1, Math.round(image.naturalHeight * scale))
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const context = canvas.getContext('2d')
  if (!context) throw new Error(t('Das Bild lässt sich nicht umrechnen.'))
  // JPEG knows no transparency: without a background transparent areas turn black.
  context.fillStyle = '#fff'
  context.fillRect(0, 0, width, height)
  context.drawImage(image, 0, 0, width, height)
  return new Promise((resolve, reject) =>
    canvas.toBlob(
      (blob) =>
        blob ? resolve({ blob, width, height }) : reject(new Error(t('Das Bild lässt sich nicht umrechnen.'))),
      'image/jpeg',
      QUALITY,
    ),
  )
}

/** Vector graphics and animated GIFs must stay as they are – re-encoding would destroy them. */
export function keepsOriginalEncoding(file: File): boolean {
  return file.type === 'image/svg+xml' || file.type === 'image/gif'
}

/**
 * Turns a photo into a handy JPEG. If it is still too large, the edge shrinks
 * further – a smaller picture beats an upload that hangs.
 */
export async function downscaleImage(file: File): Promise<ScaledImage> {
  const image = await loadImage(file)
  let edge = MAX_EDGE
  let result = await draw(image, edge)
  while (result.blob.size > MAX_BYTES && edge > MIN_EDGE) {
    edge = Math.round(edge * 0.75)
    result = await draw(image, edge)
  }
  return result
}
