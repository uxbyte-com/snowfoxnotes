/**
 * The block types a line can be given. The slash menu and "Umwandeln in" use
 * the same list.
 */
import type { ChainedCommands, Editor } from '@tiptap/core'
import type { IconName } from '../ui/dom'
import { t } from './i18n'
import { containsFolded } from './search'

/** Entries that open a dialog or file picker instead of setting a block type. */
export type DialogKind = 'noteLink' | 'image' | 'file' | 'diagram' | 'taskDay'

export interface BlockDefinition {
  id: string
  label: string
  hint: string
  icon: IconName
  keywords: string[]
  /** Inserted instead of converted – therefore absent from "Umwandeln in". */
  insertOnly?: boolean
  opensDialog?: DialogKind
  isActive: (editor: Editor) => boolean
  apply: (chain: ChainedCommands) => ChainedCommands
}

/** Label and hint are getters – the language is read from the page when they are shown. */
export const BLOCKS: BlockDefinition[] = [
  {
    id: 'paragraph',
    get label() {
      return t('Text')
    },
    get hint() {
      return t('Normaler Absatz')
    },
    icon: 'text',
    keywords: ['absatz', 'normal', 'p', 'paragraph'],
    isActive: (editor) => editor.isActive('paragraph') && !editor.isActive('listItem') && !editor.isActive('taskItem'),
    apply: (chain) => chain.setParagraph(),
  },
  {
    id: 'heading1',
    get label() {
      return t('Überschrift 1')
    },
    get hint() {
      return t('Große Abschnittsüberschrift')
    },
    icon: 'h1',
    keywords: ['h1', 'titel', 'uberschrift', 'heading', 'title'],
    isActive: (editor) => editor.isActive('heading', { level: 1 }),
    apply: (chain) => chain.setNode('heading', { level: 1 }),
  },
  {
    id: 'heading2',
    get label() {
      return t('Überschrift 2')
    },
    get hint() {
      return t('Mittlere Abschnittsüberschrift')
    },
    icon: 'h2',
    keywords: ['h2', 'uberschrift', 'heading'],
    isActive: (editor) => editor.isActive('heading', { level: 2 }),
    apply: (chain) => chain.setNode('heading', { level: 2 }),
  },
  {
    id: 'heading3',
    get label() {
      return t('Überschrift 3')
    },
    get hint() {
      return t('Kleine Abschnittsüberschrift')
    },
    icon: 'h3',
    keywords: ['h3', 'uberschrift', 'heading'],
    isActive: (editor) => editor.isActive('heading', { level: 3 }),
    apply: (chain) => chain.setNode('heading', { level: 3 }),
  },
  {
    id: 'bulletList',
    get label() {
      return t('Aufzählung')
    },
    get hint() {
      return t('Liste mit Punkten')
    },
    icon: 'bulletList',
    keywords: ['liste', 'punkte', 'ul', 'list', 'bullet'],
    isActive: (editor) => editor.isActive('bulletList'),
    apply: (chain) => chain.toggleBulletList(),
  },
  {
    id: 'orderedList',
    get label() {
      return t('Nummerierte Liste')
    },
    get hint() {
      return t('Liste mit Ziffern')
    },
    icon: 'orderedList',
    keywords: ['liste', 'nummer', 'ol', 'zahlen', 'list', 'numbered'],
    isActive: (editor) => editor.isActive('orderedList'),
    apply: (chain) => chain.toggleOrderedList(),
  },
  {
    id: 'taskList',
    get label() {
      return t('Aufgabenliste')
    },
    get hint() {
      return t('Liste zum Abhaken')
    },
    icon: 'taskList',
    keywords: ['todo', 'aufgabe', 'haken', 'checkbox', 'task'],
    isActive: (editor) => editor.isActive('taskList'),
    apply: (chain) => chain.toggleTaskList(),
  },
  {
    id: 'datedTask',
    get label() {
      return t('Aufgabe mit Termin')
    },
    get hint() {
      return t('Zum Abhaken, steht im Kalender')
    },
    icon: 'calendar',
    keywords: ['termin', 'datum', 'fällig', 'kalender', 'tag', 'due', 'date', 'deadline', 'calendar'],
    insertOnly: true,
    opensDialog: 'taskDay',
    isActive: () => false,
    apply: (chain) => chain,
  },
  {
    id: 'blockquote',
    get label() {
      return t('Zitat')
    },
    get hint() {
      return t('Eingerückt mit Strich')
    },
    icon: 'quote',
    keywords: ['zitat', 'quote'],
    isActive: (editor) => editor.isActive('blockquote'),
    apply: (chain) => chain.toggleBlockquote(),
  },
  {
    id: 'spoiler',
    get label() {
      return t('Zum Aufdecken')
    },
    get hint() {
      return t('Sichtbare Frage, verdeckte Antwort')
    },
    icon: 'reveal',
    keywords: [
      'spoiler',
      'karteikarte',
      'lernen',
      'frage',
      'antwort',
      'aufklappen',
      'verdecken',
      'toggle',
      'flashcard',
      'learn',
      'question',
      'answer',
      'hide',
    ],
    isActive: (editor) => editor.isActive('details'),
    // The block (or the chosen ones) becomes the hidden part; the caret waits in the visible line.
    apply: (chain) => chain.setDetails(),
  },
  {
    id: 'codeBlock',
    get label() {
      return t('Codeblock')
    },
    get hint() {
      return t('Feste Breite, kein Umbruch')
    },
    icon: 'codeBlock',
    keywords: ['code', 'quelltext'],
    isActive: (editor) => editor.isActive('codeBlock'),
    apply: (chain) => chain.setNode('codeBlock'),
  },
  {
    id: 'image',
    get label() {
      return t('Bild')
    },
    get hint() {
      return t('Aus der Mediathek oder Kamera')
    },
    icon: 'image',
    keywords: ['bild', 'foto', 'grafik', 'kamera', 'image', 'photo', 'picture', 'camera'],
    insertOnly: true,
    opensDialog: 'image',
    isActive: () => false,
    apply: (chain) => chain,
  },
  {
    id: 'table',
    get label() {
      return t('Tabelle')
    },
    get hint() {
      return t('Drei Spalten mit Kopfzeile')
    },
    icon: 'table',
    keywords: ['tabelle', 'table', 'raster', 'spalten', 'grid', 'columns'],
    insertOnly: true,
    isActive: (editor) => editor.isActive('table'),
    apply: (chain) => chain.insertTable({ rows: 3, cols: 3, withHeaderRow: true }),
  },
  {
    id: 'diagram',
    get label() {
      return t('Diagramm')
    },
    get hint() {
      return t('Flussdiagramm, Sequenz, Zeitplan, Mindmap')
    },
    icon: 'diagram',
    keywords: ['mermaid', 'graph', 'flowchart', 'sequenz', 'gantt', 'mindmap', 'schaubild', 'diagram', 'chart'],
    insertOnly: true,
    opensDialog: 'diagram',
    isActive: (editor) => editor.isActive('noteDiagram'),
    apply: (chain) => chain,
  },
  {
    id: 'file',
    get label() {
      return t('Datei anhängen')
    },
    get hint() {
      return t('PDF, Tabelle, was auch immer')
    },
    icon: 'attach',
    keywords: ['datei', 'anhang', 'pdf', 'dokument', 'anhängen', 'file', 'attachment', 'document'],
    insertOnly: true,
    opensDialog: 'file',
    isActive: () => false,
    apply: (chain) => chain,
  },
  {
    id: 'noteLink',
    get label() {
      return t('Notiz verlinken')
    },
    get hint() {
      return t('Verweis auf eine andere Notiz')
    },
    icon: 'noteLink',
    keywords: ['verweis', 'link', 'referenz', 'notiz', 'reference', 'note'],
    insertOnly: true,
    opensDialog: 'noteLink',
    isActive: () => false,
    apply: (chain) => chain,
  },
  {
    id: 'horizontalRule',
    get label() {
      return t('Trennlinie')
    },
    get hint() {
      return t('Waagerechter Strich')
    },
    icon: 'rule',
    keywords: ['linie', 'trenner', 'hr', 'divider', 'line', 'rule'],
    insertOnly: true,
    isActive: () => false,
    apply: (chain) => chain.setHorizontalRule(),
  },
]

/** Blocks whose label or keywords contain the query (accent-insensitive, so "uberschrift" finds "Überschrift"). */
export function searchBlocks(query: string): BlockDefinition[] {
  const term = query.trim()
  if (!term) return BLOCKS
  return BLOCKS.filter(
    (block) => containsFolded(block.label, term) || block.keywords.some((word) => containsFolded(word, term)),
  )
}
