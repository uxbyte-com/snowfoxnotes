/**
 * Links to other notes as a node of their own in the editor. A chip is
 * inserted, not editable text – the target note is chosen in the link dialog.
 */
import { Node, mergeAttributes } from '@tiptap/core'
import { EditorAttr, noteLinkFallback } from '../../lib/markdown'

export const NoteLink = Node.create({
  name: 'noteLink',
  inline: true,
  group: 'inline',
  atom: true,
  selectable: true,
  draggable: false,

  addAttributes() {
    return {
      noteId: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.noteId) ?? '',
        renderHTML: (attributes) => ({ [EditorAttr.noteId]: String(attributes.noteId ?? '') }),
      },
      label: {
        default: noteLinkFallback(),
        parseHTML: (element) =>
          element.getAttribute(EditorAttr.noteLabel) || (element.textContent ?? noteLinkFallback()),
        renderHTML: (attributes) => ({ [EditorAttr.noteLabel]: String(attributes.label ?? '') }),
      },
      /** The target no longer exists – set on load, never stored. */
      missing: {
        default: false,
        parseHTML: (element) => element.getAttribute(EditorAttr.missing) === 'true',
        renderHTML: (attributes) =>
          attributes.missing ? { [EditorAttr.missing]: 'true', class: 'note-link--missing' } : {},
      },
    }
  },

  parseHTML() {
    return [{ tag: `a[${EditorAttr.noteId}]` }]
  },

  renderHTML({ HTMLAttributes, node }) {
    return ['a', mergeAttributes({ class: 'note-link' }, HTMLAttributes), String(node.attrs.label ?? '')]
  },

  renderText({ node }) {
    return String(node.attrs.label ?? '')
  },
})
