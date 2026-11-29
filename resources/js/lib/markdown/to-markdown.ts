import { t } from '../i18n'
import TurndownService from 'turndown'
import {
  attachmentMarkdown,
  EditorAttr,
  fileNameFallback,
  imageMarkdown,
  mentionMarkdown,
  noteLinkMarkdown,
  SPOILER_MARKER,
} from './references'

const turndown = new TurndownService({
  headingStyle: 'atx',
  bulletListMarker: '-',
  codeBlockStyle: 'fenced',
  emDelimiter: '*',
  strongDelimiter: '**',
  hr: '---',
})

/** Narrows turndown's node to an element (rules only see elements). */
const element = (node: TurndownService.Node): HTMLElement => node as HTMLElement

// Markdown has no underline – keep it as HTML, marked reads it back.
turndown.keep(['u'])

// Images go back as a reference, never as data: otherwise the whole file
// would sit in the markdown and be written with every keystroke.
turndown.addRule('noteImage', {
  filter: (node) => node.nodeName === 'IMG' && node.hasAttribute(EditorAttr.imageId),
  replacement: (_content, node) =>
    imageMarkdown(element(node).getAttribute(EditorAttr.imageId) ?? '', element(node).getAttribute('alt') ?? ''),
})

// Attachments go back like images as a reference – the name sits in the link,
// the file stays in the library.
turndown.addRule('noteFile', {
  filter: (node) => node.nodeName === 'A' && node.hasAttribute(EditorAttr.fileId),
  replacement: (content, node) =>
    attachmentMarkdown(
      element(node).getAttribute(EditorAttr.fileId) ?? '',
      element(node).getAttribute(EditorAttr.name) || content || fileNameFallback(),
    ),
})

// Diagrams back into a ```mermaid block – the usual notation: the note stays
// readable outside this app, and GitHub draws it by itself.
turndown.addRule('noteDiagram', {
  filter: (node) => node.nodeName === 'DIV' && node.hasAttribute(EditorAttr.diagram),
  replacement: (_content, node) => {
    const source = (element(node).getAttribute(EditorAttr.diagram) ?? '').trim()
    return source ? `\n\n\`\`\`mermaid\n${source}\n\`\`\`\n\n` : ''
  },
})

turndown.addRule('noteMention', {
  filter: (node) => node.nodeName === 'A' && node.hasAttribute(EditorAttr.person),
  replacement: (content, node) =>
    mentionMarkdown(
      element(node).getAttribute(EditorAttr.person) ?? '',
      element(node).getAttribute(EditorAttr.name) || content || t('Jemand'),
    ),
})

turndown.addRule('noteLink', {
  filter: (node) => node.nodeName === 'A' && node.hasAttribute(EditorAttr.noteId),
  replacement: (content, node) =>
    noteLinkMarkdown(
      element(node).getAttribute(EditorAttr.noteId) ?? '',
      element(node).getAttribute(EditorAttr.noteLabel) || content,
    ),
})

/**
 * Tables back into pipe notation. Turndown does not know them and would leave
 * raw HTML. Built from the node itself, not from the converted content: only
 * that way rows and columns stay together. Each cell's content goes through
 * the same conversion so bold and italic inside survive.
 */
turndown.addRule('table', {
  filter: 'table',
  replacement: (_content, node) => {
    const rows = Array.from(element(node).querySelectorAll('tr'))
    const [headerRow, ...bodyRows] = rows
    if (!headerRow) return ''

    const cells = (row: Element) =>
      Array.from(row.children).map((cell) =>
        turndown
          .turndown((cell as HTMLElement).innerHTML)
          // A cell is one line: line breaks and pipes would tear the table apart.
          .replace(/\n+/g, ' ')
          .replace(/\|/g, '\\|')
          .trim(),
      )

    const header = cells(headerRow)
    const body = bodyRows.map(cells)
    const width = Math.max(header.length, ...body.map((row) => row.length))
    const line = (row: string[]) => `| ${Array.from({ length: width }, (_, i) => row[i] ?? ' ').join(' | ')} |`

    return `\n\n${[line(header), `| ${Array<string>(width).fill('---').join(' | ')} |`, ...body.map(line)].join('\n')}\n\n`
  },
})

/**
 * Blocks to reveal back into a collapsed callout. Built from the node like
 * tables: the title is one line, the hidden part goes in quoted, line by line.
 */
turndown.addRule('spoiler', {
  filter: 'details',
  replacement: (_content, node) => {
    const summary = element(node).querySelector(':scope > summary')
    const hidden = element(node).querySelector(':scope > div[data-type="detailsContent"]')
    const title = turndown
      .turndown(summary?.innerHTML ?? '')
      .replace(/\n+/g, ' ')
      .trim()
    const body = hidden ? turndown.turndown(hidden.innerHTML).trim() : ''
    const lines = body ? body.split('\n').map((line) => (line ? `> ${line}` : '>')) : []
    return `\n\n${[`${SPOILER_MARKER}${title}`.trimEnd(), ...lines].join('\n')}\n\n`
  },
})

turndown.addRule('strikethrough', {
  filter: ['del', 's'],
  replacement: (content) => `~~${content}~~`,
})

turndown.addRule('highlight', {
  filter: ['mark'],
  replacement: (content) => `==${content}==`,
})

/**
 * Recognizes task items. marked (see to-html.ts) sets `data-type="taskItem"`;
 * TipTap emits `<li data-checked>` inside `ul[data-type="taskList"]`.
 */
function isTaskItem(node: Node): boolean {
  if (node.nodeName !== 'LI') return false
  const item = node as HTMLElement
  if (item.getAttribute('data-type') === 'taskItem') return true
  if (item.hasAttribute('data-checked')) return true
  return item.parentElement?.getAttribute('data-type') === 'taskList'
}

// The <label> with checkbox and screen-reader text is pure presentation.
turndown.addRule('taskItemLabel', {
  filter: (node) => node.nodeName === 'LABEL' && node.parentElement !== null && isTaskItem(node.parentElement),
  replacement: () => '',
})

turndown.addRule('taskItem', {
  filter: (node) => isTaskItem(node),
  replacement: (content, node) => {
    const item = element(node)
    const checkbox = item.querySelector<HTMLInputElement>('input[type="checkbox"]')
    const checked =
      item.getAttribute('data-checked') === 'true' ||
      (checkbox !== null && (checkbox.hasAttribute('checked') || checkbox.checked))
    const body = content.replace(/^\n+/, '').replace(/\n+$/, '').replace(/\n/g, '\n      ')
    const suffix = node.nextSibling ? '\n' : ''
    return `- [${checked ? 'x' : ' '}] ${body}${suffix}`
  },
})

export function htmlToMarkdown(html: string): string {
  if (!html || html === '<p></p>') return ''
  return turndown.turndown(html).trim()
}
