/**
 * What a stroke looks like.
 *
 * Not as a line but as an area: perfect-freehand computes the **outline** of a
 * pen nib from position, pressure and speed. That is the difference between a
 * cable and ink – the line swells where you press and runs out where you lift.
 *
 * The math lives here and not in the drawing layer so tests can measure it
 * without needing a canvas.
 */
import { getStroke } from 'perfect-freehand'
import type { Stroke } from './annotations'

/**
 * What the browser reports when nobody presses – mouse and finger know no
 * pressure. When this value appears throughout a stroke, perfect-freehand
 * derives pressure from speed: fast means thin, slow means thick.
 */
export const NO_PRESSURE = 0.5

/** Opacity of the highlighter – on screen and in the exported PDF alike. */
export const MARKER_OPACITY = 0.38

/** Device pixel ratios above this gain nothing visible and cost memory. */
const MAX_DENSITY = 2

export function canvasDensity(): number {
  return Math.min(window.devicePixelRatio || 1, MAX_DENSITY)
}

/** A point in page pixels: x, y and pressure. */
export type PixelPoint = [number, number, number]

function lacksPressureData(points: readonly number[]): boolean {
  for (let i = 2; i < points.length; i += 3) if (points[i] !== NO_PRESSURE) return false
  return true
}

export function toPagePixels(points: readonly number[], width: number, height: number): PixelPoint[] {
  const result: PixelPoint[] = []
  for (let i = 0; i + 2 < points.length; i += 3) {
    result.push([(points[i] ?? 0) * width, (points[i + 1] ?? 0) * height, points[i + 2] ?? NO_PRESSURE])
  }
  return result
}

/**
 * The outline of a pen stroke, in page pixels.
 *
 * Stands alone so tests can recompute it without a canvas: a stroke with
 * rising pressure must be wider at its end than at its start.
 */
export function penOutline(stroke: Stroke, width: number, height: number, finished: boolean): number[][] {
  if (stroke.points.length < 3) return []
  return getStroke(toPagePixels(stroke.points, width, height), {
    size: stroke.width * width,
    thinning: 0.55,
    smoothing: 0.52,
    // A little streamlining smooths hand tremor without feeling sluggish.
    streamline: 0.32,
    simulatePressure: lacksPressureData(stroke.points),
    last: finished,
    start: { taper: 0, cap: true },
    end: { taper: 0, cap: true },
  })
}

/**
 * The centerline of a marker stroke, in page pixels.
 *
 * The highlighter is **stroked**, not filled. A filled outline gets a hole
 * where the stroke turns sharply and overlaps itself: the two loops run
 * against each other and cancel out when filling. Nobody notices with a thin
 * nib; a two-centimeter marker gapes. A stroked line has no such problem – and
 * because it stays **one** path, it does not darken at intersections either.
 *
 * Returns control points: first the start, then per point the handle and the
 * target of an arc through the midpoint between two points.
 */
export function markerCenterline(stroke: Stroke, width: number, height: number): number[][] {
  const points = toPagePixels(stroke.points, width, height)
  const first = points[0]
  if (points.length < 2 || !first) return []
  const line: number[][] = [[first[0], first[1]]]
  for (let i = 1; i < points.length; i++) {
    const a = points[i - 1]
    const b = points[i]
    if (!a || !b) continue
    line.push([a[0], a[1], (a[0] + b[0]) / 2, (a[1] + b[1]) / 2])
  }
  const last = points[points.length - 1]
  if (last) line.push([last[0], last[1], last[0], last[1]])
  return line
}
