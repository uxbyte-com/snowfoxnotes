/**
 * Annotations on PDF pages.
 *
 * They sit **on top of** the document, not inside it: the file stays byte for
 * byte the one that was uploaded. A stroke is a polyline, not an image – so it
 * stays sharp at every zoom level, can be removed individually, and a whole
 * script full of notes weighs a few kilobytes instead of many megabytes.
 *
 * **All measures are fractions of the page** (0 to 1), not pixels. What was
 * drawn on the iPad sits at the same spot on the phone and the desktop – at a
 * different resolution and zoom, too.
 *
 * Stored **per page**, not per document: whoever writes on page 40 sends
 * page 40 when syncing – not the whole script.
 */
import { createId } from './id'

export type StrokeTool = 'pen' | 'marker'

export interface Stroke {
  id: string
  tool: StrokeTool
  color: string
  /** Stroke width as a fraction of the page width. */
  width: number
  /** Flat: x, y, pressure, x, y, pressure … – all between 0 and 1. */
  points: number[]
}

export interface Comment {
  id: string
  /** Fraction of the page width / height. */
  x: number
  y: number
  text: string
}

export interface PageAnnotations {
  strokes: Stroke[]
  comments: Comment[]
  updatedAt: number
}

/** All annotations, keyed per page: `noteId:page`. */
export type AnnotationStore = Record<string, PageAnnotations>

const EMPTY_PAGE: PageAnnotations = { strokes: [], comments: [], updatedAt: 0 }

/** Id prefixes are persisted in annotation data – the literals stay. */
const STROKE_ID_PREFIX = 'st_'
const COMMENT_ID_PREFIX = 'km_'

export function pageKey(noteId: string, page: number): string {
  return `${noteId}:${page}`
}

/** Splits a key again. Returns null when it does not look like one. */
export function parsePageKey(key: string): { noteId: string; page: number } | null {
  const separator = key.lastIndexOf(':')
  if (separator <= 0) return null
  const page = Number(key.slice(separator + 1))
  if (!Number.isInteger(page) || page < 1) return null
  return { noteId: key.slice(0, separator), page }
}

export function strokeId(): string {
  return createId(STROKE_ID_PREFIX)
}

export function commentId(): string {
  return createId(COMMENT_ID_PREFIX)
}

/** The annotations of one page – or an empty set. */
export function pageOf(store: AnnotationStore, noteId: string, page: number): PageAnnotations {
  return store[pageKey(noteId, page)] ?? EMPTY_PAGE
}

export function addStroke(
  store: AnnotationStore,
  noteId: string,
  page: number,
  stroke: Stroke,
  now = Date.now(),
): AnnotationStore {
  const key = pageKey(noteId, page)
  const previous = store[key] ?? EMPTY_PAGE
  return { ...store, [key]: { ...previous, strokes: [...previous.strokes, stroke], updatedAt: now } }
}

/**
 * Removes strokes that come close to a point – the eraser.
 *
 * The whole stroke is hit, not a piece of it. That is the more honest gesture:
 * you want the squiggle gone, not a hole rubbed into it.
 */
export function eraseAt(
  store: AnnotationStore,
  noteId: string,
  page: number,
  x: number,
  y: number,
  radius: number,
  now = Date.now(),
): AnnotationStore {
  const key = pageKey(noteId, page)
  const previous = store[key]
  if (!previous) return store
  const remaining = previous.strokes.filter((stroke) => !hits(stroke, x, y, radius))
  if (remaining.length === previous.strokes.length) return store
  return { ...store, [key]: { ...previous, strokes: remaining, updatedAt: now } }
}

function hits(stroke: Stroke, x: number, y: number, radius: number): boolean {
  for (let i = 0; i + 1 < stroke.points.length; i += 3) {
    const dx = (stroke.points[i] ?? 0) - x
    const dy = (stroke.points[i + 1] ?? 0) - y
    if (dx * dx + dy * dy <= radius * radius) return true
  }
  return false
}

export function undoStroke(store: AnnotationStore, noteId: string, page: number, now = Date.now()): AnnotationStore {
  const key = pageKey(noteId, page)
  const previous = store[key]
  if (!previous || previous.strokes.length === 0) return store
  return { ...store, [key]: { ...previous, strokes: previous.strokes.slice(0, -1), updatedAt: now } }
}

export function addComment(
  store: AnnotationStore,
  noteId: string,
  page: number,
  comment: Comment,
  now = Date.now(),
): AnnotationStore {
  const key = pageKey(noteId, page)
  const previous = store[key] ?? EMPTY_PAGE
  return { ...store, [key]: { ...previous, comments: [...previous.comments, comment], updatedAt: now } }
}

export function updateComment(
  store: AnnotationStore,
  noteId: string,
  page: number,
  id: string,
  text: string,
  now = Date.now(),
): AnnotationStore {
  const key = pageKey(noteId, page)
  const previous = store[key]
  if (!previous) return store
  // An empty comment is no comment – it disappears.
  const comments = text.trim()
    ? previous.comments.map((entry) => (entry.id === id ? { ...entry, text } : entry))
    : previous.comments.filter((entry) => entry.id !== id)
  return { ...store, [key]: { ...previous, comments, updatedAt: now } }
}

/** Does a page hold anything at all? Empty pages need no saving. */
export function hasContent(page: PageAnnotations): boolean {
  return page.strokes.length > 0 || page.comments.length > 0
}

/** Validates annotations read from storage or sync. */
export function normalizeAnnotations(raw: unknown): AnnotationStore {
  if (!raw || typeof raw !== 'object') return {}
  const store: AnnotationStore = {}
  for (const [key, value] of Object.entries(raw as Record<string, unknown>)) {
    if (!parsePageKey(key) || !value || typeof value !== 'object') continue
    const page = value as Partial<PageAnnotations>
    const strokes = Array.isArray(page.strokes) ? page.strokes.filter(isStroke) : []
    const comments = Array.isArray(page.comments) ? page.comments.filter(isComment) : []
    if (strokes.length === 0 && comments.length === 0) continue
    store[key] = { strokes, comments, updatedAt: Number(page.updatedAt) || Date.now() }
  }
  return store
}

function isStroke(raw: unknown): raw is Stroke {
  const stroke = raw as Partial<Stroke> | null
  return (
    typeof stroke?.id === 'string' &&
    Array.isArray(stroke.points) &&
    // Three numbers per point, at least one point.
    stroke.points.length >= 3 &&
    stroke.points.length % 3 === 0 &&
    stroke.points.every((value) => typeof value === 'number' && Number.isFinite(value))
  )
}

function isComment(raw: unknown): raw is Comment {
  const comment = raw as Partial<Comment> | null
  return (
    typeof comment?.id === 'string' &&
    typeof comment.text === 'string' &&
    Number.isFinite(comment.x) &&
    Number.isFinite(comment.y)
  )
}
