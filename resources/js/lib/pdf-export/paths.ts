/**
 * SVG paths from control points – for pdf-lib, which can draw SVG paths.
 *
 * pdf-lib flips the y axis while doing so (SVG counts downwards, PDF upwards).
 * The points arrive here already in PDF coordinates, so y is negated: mirrored
 * twice is the right way round.
 */
import type { ToPdf } from './coordinates'

function point(x: number, y: number): string {
  return `${x.toFixed(2)} ${(-y).toFixed(2)}`
}

export function penPath(outline: number[][], toPdf: ToPdf): string {
  if (outline.length < 2) return ''
  const corners = outline.map(([x = 0, y = 0]) => toPdf(x, y))
  const first = corners[0]
  if (!first) return ''
  const commands = [`M ${point(...first)}`]
  for (let i = 0; i < corners.length; i++) {
    const a = corners[i]
    const b = corners[(i + 1) % corners.length]
    if (!a || !b) continue
    commands.push(`Q ${point(...a)} ${point((a[0] + b[0]) / 2, (a[1] + b[1]) / 2)}`)
  }
  commands.push('Z')
  return commands.join(' ')
}

export function markerPath(line: number[][], toPdf: ToPdf): string {
  const first = line[0]
  if (!first) return ''
  const commands = [`M ${point(...toPdf(first[0] ?? 0, first[1] ?? 0))}`]
  for (let i = 1; i < line.length; i++) {
    const [hx = 0, hy = 0, tx = 0, ty = 0] = line[i] ?? []
    commands.push(`Q ${point(...toPdf(hx, hy))} ${point(...toPdf(tx, ty))}`)
  }
  return commands.join(' ')
}
