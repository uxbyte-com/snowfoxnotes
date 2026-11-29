/**
 * Diagrams as a block of their own in the editor.
 *
 * The document holds only the **source** – the Mermaid text – not the drawn
 * image. Drawing happens on display, and saving writes the same text back as
 * a ```mermaid block.
 */
import { t } from '../../lib/i18n'
import { Node, mergeAttributes } from '@tiptap/core'
import { EditorAttr } from '../../lib/markdown'
import { latest } from '../../lib/async'
import { renderDiagram } from '../../lib/mermaid'
import { h, iconElement } from '../../ui/dom'

const sourceOf = (attrs: Record<string, unknown>): string => (typeof attrs.source === 'string' ? attrs.source : '')

export const NoteDiagram = Node.create({
  name: 'noteDiagram',
  group: 'block',
  atom: true,
  selectable: true,
  draggable: true,

  addAttributes() {
    return {
      source: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.diagram) ?? element.textContent ?? '',
        renderHTML: (attributes) => ({ [EditorAttr.diagram]: sourceOf(attributes) }),
      },
    }
  },

  parseHTML() {
    return [{ tag: `div[${EditorAttr.diagram}]` }]
  },

  renderHTML({ HTMLAttributes, node }) {
    // The source sits inside as text – so the block stays readable in the export.
    return ['div', mergeAttributes(HTMLAttributes, { class: 'note-diagram' }), sourceOf(node.attrs)]
  },

  /** Drawn in a node view of its own: rendering takes time and is asynchronous. */
  addNodeView() {
    return ({ node }) => {
      let current = node
      const dom = h('div', { class: 'note-diagram', [EditorAttr.diagram]: sourceOf(node.attrs) })
      const renders = latest()

      const draw = () => {
        const source = sourceOf(current.attrs)
        const isCurrent = renders.start()
        dom.setAttribute(EditorAttr.diagram, source)
        dom.replaceChildren(h('p', { class: 'note-diagram__empty' }, t('Diagramm wird gezeichnet …')))
        void renderDiagram(source).then((result) => {
          if (!isCurrent()) return
          if (result.svg) {
            // The SVG comes from Mermaid with securityLevel "strict" – scripts are removed there.
            const image = h('div', { class: 'note-diagram__image' })
            image.innerHTML = result.svg
            dom.replaceChildren(image)
          } else {
            // The source stays visible – otherwise nobody would know what to fix.
            dom.replaceChildren(
              h(
                'div',
                { class: 'note-diagram__error' },
                iconElement('info'),
                h('span', {}, result.error ?? t('Das Diagramm ließ sich nicht zeichnen.')),
                h('pre', {}, source),
              ),
            )
          }
        })
      }
      draw()

      return {
        dom,
        update(updated) {
          if (updated.type !== current.type) return false
          const changed = sourceOf(updated.attrs) !== sourceOf(current.attrs)
          current = updated
          if (changed) draw()
          return true
        },
        selectNode() {
          dom.classList.add('note-diagram--selected')
        },
        deselectNode() {
          dom.classList.remove('note-diagram--selected')
        },
        ignoreMutation: () => true,
      }
    }
  },
})
