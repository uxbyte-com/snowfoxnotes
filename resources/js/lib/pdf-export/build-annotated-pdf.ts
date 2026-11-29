/**
 * The PDF with everything written on it.
 *
 * In the app the annotations sit **on top of** the document; the file itself
 * stays untouched. Whoever wants to pass it on needs a file that contains the
 * strokes – in a way every PDF program shows.
 *
 * So the page image is not stored; the strokes are drawn into the page as
 * **vectors**: the same outline the pen has on screen, the same centerline of
 * the marker. That stays sharp at any zoom and weighs kilobytes, not
 * megabytes. Comments become real PDF notes (the yellow sticky that Preview
 * and Acrobat know).
 *
 * pdf-lib is loaded only when somebody downloads – like pdf.js.
 */
import type { PDFPage } from 'pdf-lib'
import { type AnnotationStore, pageOf } from '../annotations'
import { MARKER_OPACITY, markerCenterline, penOutline } from '../ink'
import { hexToRgb, toPdfCoordinates } from './coordinates'
import { markerPath, penPath } from './paths'

/** Width and height of the sticky-note icon in PDF points. */
const STICKY_SIZE = 20

type PdfLib = typeof import('pdf-lib')

/**
 * Builds a new PDF from the file and the annotations of a note.
 * Pages without annotations stay byte for byte as they were.
 */
export async function buildAnnotatedPdf(
  data: ArrayBuffer,
  annotations: AnnotationStore,
  noteId: string,
): Promise<Uint8Array> {
  const lib = await import('pdf-lib')
  const document = await lib.PDFDocument.load(data, { ignoreEncryption: true })

  document.getPages().forEach((page, index) => {
    const content = pageOf(annotations, noteId, index + 1)
    if (content.strokes.length === 0 && content.comments.length === 0) return

    const box = page.getCropBox()
    const rotation = page.getRotation().angle
    const landscape = rotation % 180 !== 0
    // Page size as the viewer shows it – in PDF points.
    const width = landscape ? box.height : box.width
    const height = landscape ? box.width : box.height
    const toPdf = (x: number, y: number) => toPdfCoordinates(x / width, y / height, box, rotation)

    for (const stroke of content.strokes) {
      const [r, g, b] = hexToRgb(stroke.color)
      if (stroke.tool === 'marker') {
        drawMarker(
          page,
          lib,
          markerPath(markerCenterline(stroke, width, height), toPdf),
          lib.rgb(r, g, b),
          stroke.width * width,
        )
        continue
      }
      const path = penPath(penOutline(stroke, width, height, true), toPdf)
      if (path) page.drawSvgPath(path, { x: 0, y: 0, color: lib.rgb(r, g, b), borderWidth: 0 })
    }

    for (const comment of content.comments) {
      if (!comment.text.trim()) continue
      const [x, y] = toPdfCoordinates(comment.x, comment.y, box, rotation)
      const sticky = document.context.obj({
        Type: 'Annot',
        Subtype: 'Text',
        Rect: [x, y - STICKY_SIZE, x + STICKY_SIZE, y],
        Contents: lib.PDFHexString.fromText(comment.text),
        T: lib.PDFHexString.fromText('Snowfox Notes'),
        Name: 'Comment',
        // Print it, but do not pop it open over the text.
        F: 4,
        Open: false,
        C: [1, 0.62, 0.04],
      })
      page.node.addAnnot(document.context.register(sticky))
    }
  })

  return document.save({ useObjectStreams: false })
}

/**
 * The marker: half transparent, behind the text (`Multiply`), round joins and
 * flat ends – like on screen. pdf-lib has no option for the join style when
 * drawing paths, so it is set as graphics state before.
 */
function drawMarker(
  page: PDFPage,
  lib: PdfLib,
  path: string,
  color: ReturnType<PdfLib['rgb']>,
  thickness: number,
): void {
  if (!path) return
  page.pushOperators(lib.pushGraphicsState(), lib.setLineJoin(lib.LineJoinStyle.Round))
  page.drawSvgPath(path, {
    x: 0,
    y: 0,
    borderColor: color,
    borderWidth: thickness,
    borderOpacity: MARKER_OPACITY,
    borderLineCap: lib.LineCapStyle.Butt,
    blendMode: lib.BlendMode.Multiply,
  })
  page.pushOperators(lib.popGraphicsState())
}
