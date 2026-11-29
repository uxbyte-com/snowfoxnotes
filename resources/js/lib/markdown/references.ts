/**
 * The storage format around markdown – shared with the PHP side
 * (App\Support\Text\Markdown, App\Support\Text\NoteLinks).
 *
 * The scheme prefixes `bild:`, `datei:` and `person:` and the `[[id|label]]`
 * link syntax are persisted in every note. They are German for historical
 * reasons and must never change.
 */
import { t } from '../i18n'

/** Image reference in markdown: `bild:` plus id. */
export const IMAGE_PREFIX = 'bild:'
/** Attachment reference: `datei:` plus id. */
export const FILE_PREFIX = 'datei:'
/** Reference to an account of this instance: `person:` plus id. */
export const PERSON_PREFIX = 'person:'

/** `[[id|label]]` – a link to another note; `[[label]]` without id is a dangling link. */
export const NOTE_LINK_PATTERN = /^\[\[([^\]|]+)(?:\|([^\]]*))?\]\]/

/**
 * A block to reveal is a collapsed Obsidian callout: `> [!spoiler]- Title`,
 * the hidden part quoted below. Any collapsed callout reads as one – Obsidian's
 * `[!faq]-` too; it is written back as `spoiler`.
 */
export const SPOILER_MARKER = '> [!spoiler]- '
/** Title line and the quoted lines below it. */
export const SPOILER_PATTERN = /^ {0,3}>[^\S\n]*\[!\w+\]-[^\S\n]*([^\n]*)\n?((?: {0,3}>[^\n]*(?:\n|$))*)/
/** Where the next one starts – for marked, which looks ahead before it tokenizes. */
export const SPOILER_START = /^ {0,3}>[^\S\n]*\[!\w+\]-/m

/** Fallback label of a note link without one – user-facing, so in the page language. */
export const noteLinkFallback = (): string => t('Notiz')
export const fileNameFallback = (): string => t('Datei')
export const untitledNote = (): string => t('Ohne Titel')

/**
 * Attributes of the editor HTML (TipTap input/output). They exist only in the
 * browser between markdown and editor, so their names are free to choose.
 */
export const EditorAttr = {
  imageId: 'data-image-id',
  fileId: 'data-file-id',
  diagram: 'data-diagram',
  person: 'data-person',
  noteId: 'data-note-id',
  noteLabel: 'data-note-label',
  name: 'data-name',
  size: 'data-size',
  mime: 'data-mime',
  missing: 'data-missing',
} as const

/** What the server knows about a file. The bytes live there; markdown holds only the id. */
export interface FileMeta {
  kind?: string
  name?: string
  mime?: string
  size?: number
  width?: number | null
  height?: number | null
}

export type FileStore = Record<string, FileMeta>

/** Removes brackets that would break a reference apart. */
function stripBrackets(text: string): string {
  return text.replace(/[[\]]/g, '')
}

/** `![description](bild:ID)` – the notation stored in markdown. */
export function imageMarkdown(id: string, alt = ''): string {
  return `![${stripBrackets(alt)}](${IMAGE_PREFIX}${id})`
}

/** `[Name](datei:ID)` – the notation stored in markdown. */
export function attachmentMarkdown(id: string, name: string): string {
  return `[${stripBrackets(name)}](${FILE_PREFIX}${id})`
}

/** `[@Name](person:ID)` – the notation stored in markdown. */
export function mentionMarkdown(personId: string, name: string): string {
  return `[@${stripBrackets(name.replace(/^@/, ''))}](${PERSON_PREFIX}${personId})`
}

/** `[[id|label]]` – labels lose characters that would end the link early. */
export function noteLinkMarkdown(noteId: string, label: string): string {
  const clean = (label || noteLinkFallback())
    .replace(/[[\]|]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
  return noteId ? `[[${noteId}|${clean}]]` : `[[${clean}]]`
}
