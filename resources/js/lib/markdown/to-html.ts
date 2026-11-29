/**
 * Markdown (storage format) → HTML for the TipTap editor. The user never sees
 * markdown – it is a pure storage format.
 */
import { Marked, type Token, type Tokens } from 'marked'
import { escapeHtml } from '../html'
import { fileUrl } from '../urls'
import {
  EditorAttr,
  fileNameFallback,
  FILE_PREFIX,
  IMAGE_PREFIX,
  NOTE_LINK_PATTERN,
  PERSON_PREFIX,
  SPOILER_PATTERN,
  SPOILER_START,
  type FileStore,
} from './references'

interface NoteLinkToken extends Tokens.Generic {
  type: 'noteLink'
  raw: string
  noteId: string
  label: string
}

interface HighlightToken extends Tokens.Generic {
  type: 'highlight'
  raw: string
  text: string
  tokens: Token[]
}

interface SpoilerToken extends Tokens.Generic {
  type: 'spoiler'
  raw: string
  title: Token[]
  body: Token[]
}

const marked = new Marked({ gfm: true, breaks: false, async: false })

// ==highlighted== becomes <mark> so highlighting survives the round trip;
// [[id|label]] becomes a link to another note; a collapsed callout
// (`> [!spoiler]- Frage`) becomes a block to reveal.
marked.use({
  extensions: [
    {
      name: 'spoiler',
      level: 'block',
      start: (src: string) => SPOILER_START.exec(src)?.index,
      tokenizer(src: string) {
        const match = SPOILER_PATTERN.exec(src)
        if (!match) return undefined
        const [raw, title = '', rest = ''] = match
        const body = rest
          .split('\n')
          .map((line) => line.replace(/^ {0,3}> ?/, ''))
          .join('\n')
        const token: SpoilerToken = {
          type: 'spoiler',
          raw,
          title: this.lexer.inlineTokens(title.trim()),
          body: this.lexer.blockTokens(body, []),
        }
        return token
      },
      renderer(token) {
        const spoiler = token as SpoilerToken
        // The hidden part is never empty – TipTap's content wants a block.
        const body = this.parser.parse(spoiler.body) || '<p></p>'
        return `<details class="spoiler"><summary>${this.parser.parseInline(spoiler.title)}</summary><div data-type="detailsContent">${body}</div></details>`
      },
    },
    {
      name: 'noteLink',
      level: 'inline',
      start: (src: string) => src.indexOf('[['),
      tokenizer(src: string) {
        const match = NOTE_LINK_PATTERN.exec(src)
        if (!match) return undefined
        const [raw, first = '', second] = match
        const token: NoteLinkToken = {
          type: 'noteLink',
          raw,
          noteId: second === undefined ? '' : first,
          label: second ?? first,
        }
        return token
      },
      renderer(token) {
        const link = token as NoteLinkToken
        const label = escapeHtml(link.label).replace(/&#39;/g, "'")
        // The id comes from the text as well – unescaped, `[[x" data-person="7|y]]` would forge attributes.
        const id = escapeHtml(link.noteId)
        return `<a class="note-link" ${EditorAttr.noteId}="${id}" ${EditorAttr.noteLabel}="${label}">${label}</a>`
      },
    },
    {
      name: 'highlight',
      level: 'inline',
      start: (src: string) => src.indexOf('=='),
      tokenizer(src: string) {
        const match = /^==(?=\S)([\s\S]*?\S)==/.exec(src)
        if (!match) return undefined
        const text = match[1] ?? ''
        const token: HighlightToken = { type: 'highlight', raw: match[0], text, tokens: this.lexer.inlineTokens(text) }
        return token
      },
      renderer(token) {
        return `<mark>${this.parser.parseInline((token as HighlightToken).tokens)}</mark>`
      },
    },
  ],
})

/**
 * marked renders task lists as `<li><input type="checkbox">`; TipTap expects
 * `<ul data-type="taskList"><li data-type="taskItem" data-checked>`.
 */
function upgradeTaskLists(doc: Document): void {
  // An empty task (`- [ ] ` waiting to be filled in, as templates have them) is no task to marked – only "[ ]".
  for (const item of Array.from(doc.querySelectorAll('li'))) {
    const empty = /^\[([ xX])\]$/.exec(item.textContent?.trim() ?? '')
    if (empty && item.children.length === 0) {
      const box = doc.createElement('input')
      box.type = 'checkbox'
      if (empty[1] !== ' ') box.setAttribute('checked', '')
      item.replaceChildren(box)
    }
  }
  for (const item of Array.from(doc.querySelectorAll('li'))) {
    const input = item.querySelector('input[type="checkbox"]')
    if (!input || input.parentElement?.closest('li') !== item) continue
    const checked = input.hasAttribute('checked')
    input.remove()
    item.setAttribute('data-type', 'taskItem')
    item.setAttribute('data-checked', String(checked))
    item.parentElement?.setAttribute('data-type', 'taskList')
  }
}

/**
 * Replaces `![…](bild:ID)` with the actual image. The id stays on the element –
 * that is how the way back to markdown knows only the reference may be
 * written, never the data.
 */
function resolveImages(doc: Document, files: FileStore): void {
  for (const image of Array.from(doc.querySelectorAll('img'))) {
    const src = image.getAttribute('src') ?? ''
    if (!src.startsWith(IMAGE_PREFIX)) continue
    const id = src.slice(IMAGE_PREFIX.length)
    image.setAttribute(EditorAttr.imageId, id)
    const stored = files[id]
    if (stored) {
      image.setAttribute('src', fileUrl(id))
      if (stored.width) image.setAttribute('width', String(stored.width))
      if (stored.height) image.setAttribute('height', String(stored.height))
    } else {
      // Not synced yet or deleted: keep the space, invent nothing.
      image.removeAttribute('src')
      image.setAttribute(EditorAttr.missing, 'true')
    }
  }
}

/**
 * Turns `[Name](datei:ID)` into attachment blocks. The data stays outside:
 * the block carries only id, name and size; the file opens on tap.
 */
function resolveAttachments(doc: Document, files: FileStore): void {
  for (const anchor of Array.from(doc.querySelectorAll('a'))) {
    const href = anchor.getAttribute('href') ?? ''
    if (!href.startsWith(FILE_PREFIX)) continue
    const id = href.slice(FILE_PREFIX.length)
    const stored = files[id]
    anchor.setAttribute(EditorAttr.fileId, id)
    anchor.removeAttribute('href')
    anchor.setAttribute(EditorAttr.name, stored?.name ?? anchor.textContent ?? fileNameFallback())
    if (stored) {
      anchor.setAttribute(EditorAttr.size, String(stored.size ?? 0))
      anchor.setAttribute(EditorAttr.mime, stored.mime ?? '')
    } else {
      // Not synced yet or deleted: keep the space, invent nothing.
      anchor.setAttribute(EditorAttr.missing, 'true')
    }
  }
}

/**
 * Turns `[@Name](person:ID)` into mentions. The name is part of the link:
 * whoever does not know the account – another device, an export – still sees
 * who was meant.
 */
function resolveMentions(doc: Document): void {
  for (const anchor of Array.from(doc.querySelectorAll('a'))) {
    const href = anchor.getAttribute('href') ?? ''
    if (!href.startsWith(PERSON_PREFIX)) continue
    anchor.setAttribute(EditorAttr.person, href.slice(PERSON_PREFIX.length))
    anchor.setAttribute(EditorAttr.name, (anchor.textContent ?? '').replace(/^@/, ''))
    anchor.removeAttribute('href')
  }
}

/**
 * Turns ```mermaid blocks into diagram blocks. marked renders them as
 * `<pre><code class="language-mermaid">`; our block carries the source and
 * draws it.
 */
function resolveDiagrams(doc: Document): void {
  for (const code of Array.from(doc.querySelectorAll('pre > code'))) {
    // marked sets the class itself – hence via the attribute.
    if (!(code.getAttribute('class') ?? '').split(/\s+/).includes('language-mermaid')) continue
    const block = doc.createElement('div')
    block.setAttribute(EditorAttr.diagram, code.textContent ?? '')
    block.className = 'note-diagram'
    block.textContent = code.textContent ?? ''
    code.parentElement?.replaceWith(block)
  }
}

/**
 * Marks note links whose target no longer exists (`missing` holds their ids).
 * Links without an id are dangling too – but only marked when the server
 * reported missing targets at all.
 */
function markMissingLinks(doc: Document, missing: string[]): void {
  if (missing.length === 0) return
  for (const anchor of Array.from(doc.querySelectorAll(`a[${EditorAttr.noteId}]`))) {
    const id = anchor.getAttribute(EditorAttr.noteId)
    if (!id || missing.includes(id)) anchor.setAttribute(EditorAttr.missing, 'true')
  }
}

/**
 * Renders stored markdown as editor HTML, resolving image/file/person/diagram
 * references and marking links to the `missing` notes.
 */
export function markdownToHtml(markdown: string, files: FileStore = {}, missing: string[] = []): string {
  if (!markdown.trim()) return ''
  const doc = new DOMParser().parseFromString(marked.parse(markdown) as string, 'text/html')
  upgradeTaskLists(doc)
  resolveImages(doc, files)
  resolveAttachments(doc, files)
  resolveMentions(doc)
  resolveDiagrams(doc)
  markMissingLinks(doc, missing)
  return doc.body.innerHTML
}
