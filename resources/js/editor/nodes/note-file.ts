/**
 * Attachments as a node of their own in the editor.
 *
 * The document holds only the file id plus name and size; the data comes from
 * the library and is needed only on tap. Unlike images an attachment sits in
 * the middle of text – hence an inline node, not a paragraph of its own:
 * `[Name](datei:ID)` stays an ordinary link in markdown.
 */
import { Node, mergeAttributes } from '@tiptap/core'
import { EditorAttr, fileNameFallback } from '../../lib/markdown'

export const NoteFile = Node.create({
  name: 'noteFile',
  group: 'inline',
  inline: true,
  atom: true,
  selectable: true,
  draggable: true,

  addAttributes() {
    return {
      fileId: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.fileId) ?? '',
        renderHTML: (attributes) => ({ [EditorAttr.fileId]: String(attributes.fileId ?? '') }),
      },
      name: {
        default: fileNameFallback(),
        parseHTML: (element) => element.getAttribute(EditorAttr.name) ?? element.textContent ?? fileNameFallback(),
        renderHTML: (attributes) => ({ [EditorAttr.name]: String(attributes.name ?? '') }),
      },
      size: {
        default: 0,
        parseHTML: (element) => Number(element.getAttribute(EditorAttr.size)) || 0,
        renderHTML: (attributes) => ({ [EditorAttr.size]: String(attributes.size ?? 0) }),
      },
      mime: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.mime) ?? '',
        renderHTML: (attributes) => (attributes.mime ? { [EditorAttr.mime]: String(attributes.mime) } : {}),
      },
      missing: {
        default: false,
        parseHTML: (element) => element.hasAttribute(EditorAttr.missing),
        renderHTML: (attributes) => (attributes.missing ? { [EditorAttr.missing]: 'true' } : {}),
      },
    }
  },

  parseHTML() {
    return [{ tag: `a[${EditorAttr.fileId}]` }]
  },

  renderHTML({ HTMLAttributes, node }) {
    // The name sits inside as text – so the node stays readable where this
    // stylesheet does not apply: the print view and the export.
    return [
      'a',
      mergeAttributes(HTMLAttributes, { class: 'note-file', draggable: 'false' }),
      String(node.attrs.name ?? fileNameFallback()),
    ]
  },
})
