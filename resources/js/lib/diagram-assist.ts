/**
 * Describe diagrams instead of typing them.
 *
 * There is no visual editor for Mermaid – the hurdle is the syntax, not the
 * thinking. That is where the assistant helps: say in plain words what should
 * be shown and get the text for it.
 *
 * The preparation lives here and not in the dialog so it can be tested
 * without a network.
 */
import { t } from './i18n'

/** This much of the existing diagram is sent along. No model needs more. */
const MAX_SOURCE_LENGTH = 4000

/**
 * What the model needs to know (German in either page language – it tells the
 * model to label in the language of the request). Strictly "only the text, nothing else": models tend to add
 * explanations and code fences. Both would land unfiltered in the field and
 * break the diagram – they are caught anyway, see `cleanDiagramSource`.
 */
const SYSTEM_PROMPT = [
  'Du schreibst Diagramme in Mermaid-Syntax.',
  'Antworte ausschließlich mit dem Mermaid-Text – keine Erklärung, keine Anrede, keine Code-Zäune, kein Markdown.',
  'Beginne mit dem Schlüsselwort der Diagrammart, etwa flowchart, sequenceDiagram, gantt, mindmap, classDiagram oder stateDiagram-v2.',
  'Wähle die Art, die zum Beschriebenen passt. Bei einer Sammlung von Gedanken um ein Thema ist das mindmap, bei einem Ablauf flowchart, bei einem Austausch zwischen Beteiligten sequenceDiagram.',
  'Beschriftungen in der Sprache der Anfrage. Halte sie kurz.',
  'Verwende keine Klammern, Anführungszeichen oder Doppelpunkte innerhalb von Beschriftungen – daran scheitert Mermaid.',
].join(' ')

export interface DiagramPrompt {
  system: string
  user: string
}

/**
 * Builds the question for the model. If a diagram exists, it is sent along:
 * then the request is a change ("add another branch"), not a fresh start, and
 * the result keeps what was already right.
 */
export function buildDiagramPrompt(request: string, existing = ''): DiagramPrompt {
  const source = existing.trim().slice(0, MAX_SOURCE_LENGTH)
  const user = source
    ? [
        t('Hier ist das bisherige Diagramm:'),
        '',
        source,
        '',
        t('Ändere es so: :request', { request: request.trim() }),
        t('Gib das vollständige geänderte Diagramm zurück, nicht nur den geänderten Teil.'),
      ].join('\n')
    : request.trim()

  return { system: SYSTEM_PROMPT, user }
}

const DIAGRAM_KEYWORDS = [
  'flowchart',
  'graph',
  'sequenceDiagram',
  'classDiagram',
  'stateDiagram-v2',
  'stateDiagram',
  'erDiagram',
  'journey',
  'gantt',
  'pie',
  'quadrantChart',
  'requirementDiagram',
  'gitGraph',
  'mindmap',
  'timeline',
  'sankey-beta',
  'xychart-beta',
  'block-beta',
  'packet-beta',
  'architecture-beta',
  'kanban',
  'radar-beta',
]

function isDiagramStart(line: string): boolean {
  return DIAGRAM_KEYWORDS.includes(line.trim().split(/\s/)[0] ?? '')
}

/**
 * Turns the answer into usable Mermaid text: removes code fences and leading
 * explanations. Models mostly follow the instruction – but "mostly" is not
 * enough when the result goes unseen into a field.
 */
export function cleanDiagramSource(answer: string): string {
  let text = answer.trim()

  // A code fence, with or without language.
  const fenced = /```(?:mermaid)?\s*\n([\s\S]*?)```/.exec(text)
  if (fenced?.[1] !== undefined) text = fenced[1]

  // An unclosed fence at the start happens too.
  text = text.replace(/^```(?:mermaid)?\s*\n?/, '').replace(/\n?```\s*$/, '')

  // Cut explanatory lines before the actual diagram – the start is recognized
  // by its keyword; everything before is filler like "Here is your diagram:".
  const lines = text.split('\n')
  const start = lines.findIndex(isDiagramStart)
  if (start > 0) text = lines.slice(start).join('\n')

  return text.trim()
}

/** Suggestions that show what is possible – and help phrasing (user-facing, in the page language). */
export function exampleRequests(): string[] {
  return [
    t('Mindmap zum Thema Urlaubsplanung mit Reise, Unterkunft und Budget'),
    t('Ablauf einer Bestellung vom Warenkorb bis zum Versand'),
    t('Wer spricht wann mit wem beim Anmelden: Gerät, Server, Datenbank'),
  ]
}
