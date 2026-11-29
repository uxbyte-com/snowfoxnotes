/**
 * Write a diagram and watch it: the Mermaid text on the left, the image on
 * the right. On top, the request to the assistant – Mermaid syntax is the one
 * hurdle of diagrams, and this is the way around it.
 */
import { diagramTemplates, renderDiagram } from '../../lib/mermaid'
import { buildDiagramPrompt, cleanDiagramSource, exampleRequests } from '../../lib/diagram-assist'
import { complete } from '../../lib/assistant-client'
import { debounce, latest } from '../../lib/async'
import { dialogFrame, openDialog } from '../../ui/dialog'
import { h, iconElement } from '../../ui/dom'
import { errorMessage } from '../../lib/errors'
import { t } from '../../lib/i18n'

/** Delay before redrawing – redrawing on every keystroke stuttered. */
const REDRAW_DELAY_MS = 250
const INDENT = '    '

function showProblem(element: HTMLElement, message: string | null): void {
  element.hidden = !message
  element.replaceChildren(iconElement('info'), document.createTextNode(message ?? ''))
}

/** The live preview: redraws after a pause and keeps the last good drawing on errors. */
function createPreview(source: HTMLTextAreaElement) {
  const element = h('div', { class: 'diagram__preview', 'aria-live': 'polite' })
  const problem = h('p', { class: 'diagram__error', role: 'status', hidden: true })
  const renders = latest()
  let lastSvg: string | null = null

  const redraw = () => {
    const isCurrent = renders.start()
    const value = source.value
    if (!value.trim()) {
      lastSvg = null
      element.replaceChildren(h('p', { class: 'diagram__empty' }, t('Die Vorschau erscheint beim Schreiben.')))
      problem.hidden = true
      return
    }
    if (!lastSvg) element.replaceChildren(h('p', { class: 'diagram__empty' }, t('Wird gezeichnet …')))
    void renderDiagram(value).then((drawn) => {
      if (!isCurrent()) return
      // On an error the last successful drawing stays.
      if (drawn.svg) {
        lastSvg = drawn.svg
        const image = h('div', { class: 'diagram__image' })
        image.innerHTML = drawn.svg
        element.replaceChildren(image)
      }
      showProblem(problem, drawn.error)
    })
  }

  return { element, problem, redraw, scheduleRedraw: debounce(redraw, REDRAW_DELAY_MS) }
}

/** Template buttons – visible only while the field is empty. */
function buildTemplates(onPick: (source: string) => void): HTMLDivElement {
  return h(
    'div',
    { class: 'diagram__templates' },
    h('span', { class: 'field__label' }, t('Oder mit einer Vorlage anfangen')),
    h(
      'div',
      { class: 'diagram__template-list' },
      ...diagramTemplates().map((template) =>
        h('button', { type: 'button', class: 'button', onclick: () => onPick(template.source) }, template.label),
      ),
    ),
  )
}

/**
 * "Describe instead of type": a request field, example requests and the call
 * to the assistant. Returns the panel plus a hook to adapt the texts to
 * whether a diagram already exists.
 */
function buildAssistPanel(source: HTMLTextAreaElement, onResult: () => void, signal: () => AbortSignal) {
  const label = h('label', { class: 'field__label', for: 'diagram-request' })
  const request = h('input', { id: 'diagram-request', class: 'diagram__request' })
  const askLabel = h('span', {}, t('Erzeugen'))
  const ask = h('button', { type: 'button', class: 'button button--primary' }, iconElement('sparkles'), askLabel)
  const problem = h('p', { class: 'diagram__error', role: 'status', hidden: true })
  const examples = h(
    'div',
    { class: 'diagram__examples' },
    ...exampleRequests().map((example) =>
      h('button', { type: 'button', class: 'diagram__example', onclick: () => (request.value = example) }, example),
    ),
  )
  const panel = h(
    'div',
    { class: 'diagram__assist' },
    label,
    h('div', { class: 'diagram__assist-row' }, request, ask),
    examples,
    problem,
  )

  const run = async () => {
    const wish = request.value.trim()
    if (!wish || ask.disabled) return
    ask.disabled = true
    request.disabled = true
    askLabel.textContent = t('Denkt nach …')
    problem.hidden = true
    const abort = signal()
    try {
      const { system, user } = buildDiagramPrompt(wish, source.value)
      const answer = await complete(
        [
          { role: 'system', content: system },
          { role: 'user', content: user },
        ],
        { signal: abort },
      )
      const clean = cleanDiagramSource(answer)
      if (!clean) throw new Error(t('Der AI-Assistant hat kein Diagramm zurückgegeben.'))
      source.value = clean
      request.value = ''
      onResult()
    } catch (error) {
      if (abort.aborted) return
      showProblem(problem, errorMessage(error, t('Der AI-Assistant hat nicht geantwortet.')))
    } finally {
      ask.disabled = false
      request.disabled = false
      askLabel.textContent = t('Erzeugen')
    }
  }
  ask.addEventListener('click', () => void run())
  request.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault()
      void run()
    }
  })

  const adaptTo = (hasDiagram: boolean) => {
    label.textContent = hasDiagram ? t('Was soll sich ändern?') : t('Beschreib, was zu sehen sein soll')
    request.placeholder = hasDiagram
      ? t('z. B. noch einen Zweig für Budget dazu')
      : t('z. B. Mindmap zum Thema Urlaubsplanung')
    examples.hidden = hasDiagram
  }

  return { panel, request, adaptTo }
}

/** What the dialog hands back: the source, and whether the AI-Assistant wrote some of it. */
export interface DiagramResult {
  source: string
  ai: boolean
}

/** Opens the dialog; resolves with the new source, or null when cancelled. */
export function openDiagramDialog(source: string, canAsk: boolean): Promise<DiagramResult | null> {
  return new Promise((resolve) => {
    let result: DiagramResult | null = null
    let ai = false
    let abort: AbortController | null = null
    openDialog({
      wide: true,
      labelledBy: 'diagram-title',
      onClose: () => {
        abort?.abort()
        resolve(result)
      },
      build: (box, close) => {
        const text = h('textarea', {
          class: 'diagram__source',
          spellcheck: 'false',
          autocapitalize: 'off',
          autocorrect: 'off',
          placeholder: `flowchart TD\n    A[${t('Anfang')}] --> B[${t('Ende')}]`,
          'aria-label': t('Mermaid-Text'),
        })
        text.value = source
        const preview = createPreview(text)
        const save = h('button', { type: 'button', class: 'button button--primary' }, t('Übernehmen'))

        const changed = () => {
          const hasDiagram = text.value.trim() !== ''
          save.disabled = !hasDiagram
          templates.hidden = hasDiagram
          assist?.adaptTo(hasDiagram)
          preview.scheduleRedraw()
        }
        const templates = buildTemplates((picked) => {
          text.value = picked
          changed()
          text.focus()
        })
        const assist = canAsk
          ? buildAssistPanel(
              text,
              () => {
                ai = true
                changed()
              },
              () => {
                abort = new AbortController()
                return abort.signal
              },
            )
          : null

        text.addEventListener('input', changed)
        // Tab indents instead of leaving the field.
        text.addEventListener('keydown', (event) => {
          if (event.key !== 'Tab' || event.shiftKey) return
          event.preventDefault()
          const { selectionStart: from, selectionEnd: to } = text
          text.value = `${text.value.slice(0, from)}${INDENT}${text.value.slice(to)}`
          text.setSelectionRange(from + INDENT.length, from + INDENT.length)
          changed()
        })
        save.addEventListener('click', () => {
          const value = text.value.trim()
          result = value ? { source: value, ai } : null
          close()
        })

        dialogFrame(box, {
          title: t('Diagramm'),
          titleId: 'diagram-title',
          content: [assist?.panel, templates, h('div', { class: 'diagram' }, text, preview.element), preview.problem],
          actions: [h('button', { type: 'button', class: 'button', onclick: close }, t('Abbrechen')), save],
        })
        changed()
        preview.redraw()
        ;(source || !assist ? text : assist.request).setAttribute('autofocus', '')
      },
    })
  })
}
