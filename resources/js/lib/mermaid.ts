/**
 * Draws diagrams.
 *
 * Mermaid is **large** – over a megabyte depending on the diagram type. It is
 * therefore loaded **only with the first diagram** (`import()`), not at app
 * start. Whoever never opens one never loads it. pdf.js takes the same route.
 *
 * Rendering goes into a string, not into the editor's tree: otherwise Mermaid
 * would hang its own nodes into the document, and TipTap would write that
 * foreign content back on the next save.
 */
import { errorMessage } from './errors'
import { t } from './i18n'

type MermaidApi = (typeof import('mermaid'))['default']

let loading: Promise<MermaidApi> | null = null

/**
 * Loads and configures Mermaid once.
 *
 * `startOnLoad: false`, because nothing should search the document by itself –
 * we tell it exactly what to draw. `securityLevel: 'strict'` lets neither
 * scripts nor foreign links from the diagram text through; a diagram may come
 * from a shared note.
 */
function mermaid(): Promise<MermaidApi> {
  loading ??= import('mermaid').then((module) => {
    module.default.initialize({
      startOnLoad: false,
      securityLevel: 'strict',
      // Read the attribute instead of guessing – applyAppearance writes it, so
      // it is right for "follow the system" as well.
      theme: document.documentElement.dataset.theme === 'dark' ? 'dark' : 'default',
      fontFamily: 'inherit',
    })
    return module.default
  })
  return loading
}

/** Running number per render – Mermaid needs a unique id for each. */
let renderCount = 0

export interface DiagramRender {
  svg: string | null
  /** What went wrong – in Mermaid's words, but readable. */
  error: string | null
}

/**
 * Turns Mermaid text into SVG.
 *
 * Errors are **returned, not thrown**: while typing, the text is incomplete
 * most of the time, and a half-written diagram is not an exception but the
 * normal state. The caller keeps showing the last successful drawing and the
 * hint next to it.
 */
export async function renderDiagram(source: string): Promise<DiagramRender> {
  const text = source.trim()
  if (!text) return { svg: null, error: null }

  renderCount += 1
  const id = `diagram-${renderCount}`
  try {
    const api = await mermaid()
    const { svg } = await api.render(id, text)
    return { svg: await purifySvg(svg), error: null }
  } catch (error) {
    // On failure Mermaid leaves a fragment in the document that it does not
    // clean up itself. Without removing it, invisible leftovers would pile up
    // at the end of the page with every keystroke.
    document.getElementById(id)?.remove()
    return { svg: null, error: readableError(error) }
  }
}

/**
 * A second net behind `securityLevel: 'strict'`: the SVG goes into the page
 * via innerHTML, its text comes from shared notes and from the AI, and Mermaid
 * has had bypasses of its own sanitising before. Labels are HTML inside
 * `foreignObject` – allowed, as Mermaid does itself; scripts and event
 * handlers are not. Loaded with Mermaid, only when a diagram is drawn.
 */
async function purifySvg(svg: string): Promise<string> {
  const { default: DOMPurify } = await import('dompurify')
  return DOMPurify.sanitize(svg, {
    USE_PROFILES: { svg: true, svgFilters: true, html: true },
    ADD_TAGS: ['foreignobject', 'style'],
    HTML_INTEGRATION_POINTS: { foreignobject: true },
  })
}

/** Mermaid's messages are useful but often preceded by noise. */
function readableError(error: unknown): string {
  const raw = errorMessage(error, String(error))
  const lines = raw
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean)
  // The first meaningful line suffices; the rest is usually a ^^^ pointer.
  return lines.find((line) => !/^[\^~\s]+$/.test(line)) ?? t('Das Diagramm ließ sich nicht zeichnen.')
}

/** A starting point for one diagram type. Every other type works too. */
export interface DiagramTemplate {
  id: string
  label: string
  source: string
}

/**
 * Starting points instead of an empty field. Whoever inserts a diagram rarely
 * wants to start from zero – and the syntax is learned fastest from an example
 * that already works. Labels and the words inside are in the page language.
 */
export function diagramTemplates(): DiagramTemplate[] {
  const device = t('Gerät')
  // Gantt task names are padded so the colons line up.
  const task = (name: string) => name.padEnd(18)
  return [
    {
      id: 'flowchart',
      label: t('Flussdiagramm'),
      source: `flowchart TD
    A[${t('Anfang')}] --> B{${t('Entscheidung')}}
    B -->|${t('ja')}| C[${t('So herum')}]
    B -->|${t('nein')}| D[${t('Oder so')}]
    C --> E[${t('Ende')}]
    D --> E`,
    },
    {
      id: 'sequence',
      label: t('Sequenzdiagramm'),
      source: `sequenceDiagram
    participant ${device}
    participant Server
    ${device}->>Server: ${t('Änderungen abliefern')}
    Server-->>${device}: ${t('Stand bestätigen')}
    Note over ${device},Server: ${t('Bei Uneinigkeit gewinnt der Server')}`,
    },
    {
      id: 'gantt',
      label: t('Zeitplan'),
      source: `gantt
    title ${t('Projektverlauf')}
    dateFormat YYYY-MM-DD
    section ${t('Vorbereitung')}
    ${task(t('Entwurf'))}:a1, 2026-01-06, 10d
    ${task(t('Abstimmung'))}:after a1, 5d
    section ${t('Umsetzung')}
    ${task(t('Bauen'))}:2026-01-26, 20d`,
    },
    {
      id: 'mindmap',
      label: 'Mindmap',
      source: `mindmap
  root((${t('Thema')}))
    ${t('Erster Ast')}
      ${t('Gedanke')}
      ${t('Noch einer')}
    ${t('Zweiter Ast')}
      ${t('Weiteres')}`,
    },
  ]
}
