/**
 * Parses JSON the server rendered into a `data-*` attribute.
 *
 * The markup is ours, so the shape is trusted; only a missing or broken value
 * is expected (e.g. during a morph) – then the fallback applies.
 */
export function parseDataJson<T>(text: string | undefined, fallback: T): T {
  if (!text) return fallback
  try {
    return JSON.parse(text) as T
  } catch {
    return fallback
  }
}

/** A JSON array of strings from a `data-*` attribute; anything else yields `[]`. */
export function parseStringList(text: string | undefined): string[] {
  const value = parseDataJson<unknown>(text, [])
  return Array.isArray(value) ? value.filter((entry): entry is string => typeof entry === 'string') : []
}
