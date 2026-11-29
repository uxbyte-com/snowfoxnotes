/**
 * Searching that finds – and can say where.
 *
 * The search compares a folded version instead of the characters themselves:
 * lower case and without accents. So "mohre" finds "Möhre", and "Strasse"
 * finds every accented spelling. What matters is that positions in the text
 * stay correct afterwards: for every folded character the original position
 * is recorded.
 */

export interface Match {
  /** Position in the original text (inclusive). */
  start: number
  /** Position in the original text (exclusive). */
  end: number
}

interface Folded {
  text: string
  /** For every position in the folded text, the position in the original. */
  origin: number[]
}

/** Folds character by character so positions stay traceable. */
function fold(text: string): Folded {
  let folded = ''
  const origin: number[] = []
  for (let i = 0; i < text.length; i += 1) {
    const char = (text[i] ?? '')
      .normalize('NFD')
      .replace(/\p{Diacritic}/gu, '')
      .toLowerCase()
    for (const part of char) {
      folded += part
      origin.push(i)
    }
  }
  return { text: folded, origin }
}

/** Only the folded text – for comparisons where positions do not matter. */
export function normalizeForSearch(text: string): string {
  return fold(text).text
}

/** Does `text` contain `term` (folded)? An empty term matches everything. */
export function containsFolded(text: string, term: string): boolean {
  const needle = normalizeForSearch(term.trim())
  return needle === '' || normalizeForSearch(text).includes(needle)
}

export function findMatches(text: string, term: string, limit = 500): Match[] {
  const needle = normalizeForSearch(term.trim())
  if (!needle) return []
  const { text: folded, origin } = fold(text)
  const matches: Match[] = []
  let from = folded.indexOf(needle)
  while (from !== -1 && matches.length < limit) {
    const start = origin[from]
    const last = origin[from + needle.length - 1]
    if (start === undefined || last === undefined) break
    matches.push({ start, end: last + 1 })
    from = folded.indexOf(needle, from + needle.length)
  }
  return matches
}
