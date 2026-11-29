/**
 * Mentioned people as a node of their own in the editor.
 *
 * The document holds the account id and the name it signs in with. In
 * markdown that becomes `[@Name](person:ID)` – an ordinary link that stays
 * readable where this app does not run.
 */
import { Node, mergeAttributes } from '@tiptap/core'
import { EditorAttr } from '../../lib/markdown'

export const NoteMention = Node.create({
  name: 'noteMention',
  inline: true,
  group: 'inline',
  atom: true,
  selectable: true,
  draggable: false,

  addAttributes() {
    return {
      personId: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.person) ?? '',
        renderHTML: (attributes) => ({ [EditorAttr.person]: String(attributes.personId ?? '') }),
      },
      name: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.name) ?? (element.textContent ?? '').replace(/^@/, ''),
        renderHTML: (attributes) => ({ [EditorAttr.name]: String(attributes.name ?? '') }),
      },
    }
  },

  parseHTML() {
    return [{ tag: `a[${EditorAttr.person}]` }]
  },

  renderHTML({ HTMLAttributes, node }) {
    return ['a', mergeAttributes({ class: 'mention' }, HTMLAttributes), `@${String(node.attrs.name ?? '')}`]
  },

  renderText({ node }) {
    return `@${String(node.attrs.name ?? '')}`
  },
})
