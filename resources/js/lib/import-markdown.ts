/**
 * Reads markdown files into notes.
 *
 * Read is what the app's own export writes: an optional header between `---`
 * lines, then the text. Foreign files have no header; then the first heading
 * or the file name decides the title.
 */

export interface ImportedNote {
  title: string
  markdown: string
  tags: string[]
  /** Folder path from the header, e.g. "Arbeit / Projekte". Empty when none is given. */
  folderPath: string
  createdAt: number | null
  /** The calendar day from the header's `date`, or a daily note's file name ("2026-11-04.md"). */
  date: string | null
}

/** `2026-11-04` at the start of a value – the day of the calendar. */
function dayOf(value: string): string | null {
  return /^(\d{4}-\d{2}-\d{2})(?![\d-])/.exec(value.trim())?.[1] ?? null
}

/** What the export writes: `key: "value"`, labels as a list. */
function parseHeader(block: string): Record<string, string> {
  const values: Record<string, string> = {}
  for (const line of block.split('\n')) {
    const match = /^([a-zA-Z_][\w-]*):\s*(.*)$/.exec(line)
    if (match?.[1] !== undefined) values[match[1]] = (match[2] ?? '').trim()
  }
  return values
}

function unquote(value: string): string {
  const trimmed = value.trim()
  if (trimmed.length >= 2 && trimmed.startsWith('"') && trimmed.endsWith('"')) {
    return trimmed.slice(1, -1).replace(/\\"/g, '"')
  }
  return trimmed
}

/** `[ "a", "b" ]` to ['a', 'b']; a single value to a one-element list. */
function parseList(value: string): string[] {
  if (!value.startsWith('[')) return value ? [unquote(value)] : []
  return value
    .slice(1, -1)
    .split(',')
    .map((entry) => unquote(entry))
    .filter(Boolean)
}

/**
 * One file to one note.
 *
 * The file name is the fallback title – without it every imported note would
 * be called "Ohne Titel" and be impossible to tell apart.
 */
export function parseMarkdownFile(text: string, fileName: string): ImportedNote {
  let body = text.replace(/^\uFEFF/, '').replace(/\r\n/g, '\n')
  let header: Record<string, string> = {}

  const withHeader = /^---\n([\s\S]*?)\n---\n?/.exec(body)
  if (withHeader) {
    header = parseHeader(withHeader[1] ?? '')
    body = body.slice(withHeader[0].length)
  }

  body = body.replace(/^\n+/, '')

  // A heading right at the start is the title, not part of the text –
  // otherwise it would appear twice in the note.
  let title = unquote(header.title ?? '')
  const firstLine = /^#\s+(.+)\n?/.exec(body)
  const heading = firstLine?.[1]?.trim()
  if (firstLine && heading !== undefined) {
    if (!title) title = heading
    if (title === heading) body = body.slice(firstLine[0].length).replace(/^\n+/, '')
  }
  if (!title) title = fileName.replace(/\.(md|markdown|txt)$/i, '').trim()

  const createdAt = header.created ? Date.parse(unquote(header.created)) : NaN

  return {
    title: title.slice(0, 200),
    markdown: body.trimEnd(),
    tags: parseList(header.labels ?? ''),
    folderPath: unquote(header.folder ?? ''),
    createdAt: Number.isFinite(createdAt) ? createdAt : null,
    date: dayOf(unquote(header.date ?? '')) ?? dayOf(fileName),
  }
}

export function isMarkdownFile(file: { name: string; type?: string }): boolean {
  return /\.(md|markdown|txt)$/i.test(file.name) || file.type === 'text/markdown' || file.type === 'text/plain'
}
