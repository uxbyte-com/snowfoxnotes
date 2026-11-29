/**
 * Where a point of the displayed page lies in the PDF's coordinate system.
 *
 * The app measures in fractions of the page **as displayed** – top left is
 * (0, 0). The PDF measures from bottom left, in points, and additionally knows
 * a rotation: a landscape scan is stored upright and only carries the note
 * "rotate by 90°". What the viewer shows as the top edge is then the left edge
 * in the file.
 */
export interface PdfBox {
  x: number
  y: number
  width: number
  height: number
}

export type ToPdf = (x: number, y: number) => [number, number]

export function toPdfCoordinates(fx: number, fy: number, box: PdfBox, rotation: number): [number, number] {
  const { x, y, width: w, height: h } = box
  switch (((rotation % 360) + 360) % 360) {
    case 90:
      return [x + fy * w, y + fx * h]
    case 180:
      return [x + (1 - fx) * w, y + fy * h]
    case 270:
      return [x + (1 - fy) * w, y + (1 - fx) * h]
    default:
      return [x + fx * w, y + (1 - fy) * h]
  }
}

/** Parses `#rgb` / `#rrggbb` into 0–1 channels; black for anything unreadable. */
export function hexToRgb(color: string): [number, number, number] {
  const hex = color.replace('#', '')
  const full = hex.length === 3 ? hex.replace(/./g, (char) => char + char) : hex.slice(0, 6)
  const value = Number.parseInt(full, 16)
  if (!Number.isFinite(value)) return [0, 0, 0]
  return [((value >> 16) & 255) / 255, ((value >> 8) & 255) / 255, (value & 255) / 255]
}
