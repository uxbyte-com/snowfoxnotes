/**
 * Painting strokes onto a canvas sheet – the drawing side of the ink layer.
 * The stroke geometry itself lives in lib/ink.ts.
 */
import { canvasDensity, MARKER_OPACITY, markerCenterline, penOutline } from '../lib/ink'
import type { Stroke } from '../lib/annotations'

/** An empty sheet occupies no memory. */
export function release(canvas: HTMLCanvasElement): void {
  if (canvas.width === 0 && canvas.height === 0) return
  canvas.width = 0
  canvas.height = 0
}

export function prepare(canvas: HTMLCanvasElement, width: number, height: number): CanvasRenderingContext2D | null {
  if (width <= 0 || height <= 0) return null
  const density = canvasDensity()
  if (canvas.width !== Math.floor(width * density) || canvas.height !== Math.floor(height * density)) {
    canvas.width = Math.floor(width * density)
    canvas.height = Math.floor(height * density)
  }
  canvas.style.width = `${width}px`
  canvas.style.height = `${height}px`

  const context = canvas.getContext('2d')
  if (!context) return null
  context.setTransform(density, 0, 0, density, 0, 0)
  context.clearRect(0, 0, width, height)
  return context
}

function colorWithOpacity(color: string, opacity: number): string {
  return opacity >= 1
    ? color
    : `${color}${Math.round(opacity * 255)
        .toString(16)
        .padStart(2, '0')}`
}

/**
 * Paints one stroke.
 *
 * The pen is filled as an area (perfect-freehand outline, see lib/ink). The
 * highlighter keeps an even width, has flat ends and sits behind the text
 * (`multiply`). Because it is stroked as **one** path it does not darken at
 * intersections – like a real one going over the same spot twice.
 */
export function paint(
  context: CanvasRenderingContext2D,
  stroke: Stroke,
  width: number,
  height: number,
  finished: boolean,
): void {
  if (stroke.points.length < 3) return
  context.save()

  if (stroke.tool === 'marker') {
    context.globalCompositeOperation = 'multiply'
    context.strokeStyle = colorWithOpacity(stroke.color, MARKER_OPACITY)
    context.lineWidth = stroke.width * width
    context.lineCap = 'butt'
    context.lineJoin = 'round'
    context.stroke(curvePath(markerCenterline(stroke, width, height)))
    context.restore()
    return
  }

  const outline = penOutline(stroke, width, height, finished)
  if (outline.length >= 2) {
    context.fillStyle = stroke.color
    context.fill(outlinePath(outline))
  }
  context.restore()
}

/** Turns the centerline's control points into a smooth stroke. */
function curvePath(line: number[][]): Path2D {
  const path = new Path2D()
  const first = line[0]
  if (!first) return path
  path.moveTo(first[0] ?? 0, first[1] ?? 0)
  for (let i = 1; i < line.length; i++) {
    const [hx = 0, hy = 0, tx = 0, ty = 0] = line[i] ?? []
    path.quadraticCurveTo(hx, hy, tx, ty)
  }
  return path
}

/** Turns the outline's corner points into a smooth, closed area. */
function outlinePath(outline: number[][]): Path2D {
  const path = new Path2D()
  const first = outline[0]
  if (!first) return path
  path.moveTo(first[0] ?? 0, first[1] ?? 0)
  for (let i = 0; i < outline.length; i++) {
    const a = outline[i]
    const b = outline[(i + 1) % outline.length]
    if (!a || !b) continue
    // Through the midpoint between two corners – that rounds the outline.
    path.quadraticCurveTo(a[0] ?? 0, a[1] ?? 0, ((a[0] ?? 0) + (b[0] ?? 0)) / 2, ((a[1] ?? 0) + (b[1] ?? 0)) / 2)
  }
  path.closePath()
  return path
}
