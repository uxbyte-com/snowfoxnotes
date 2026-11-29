/**
 * Images as a block of their own in the editor.
 *
 * The document holds only the image id; the data comes from the file library
 * and is filled in when the note loads. That keeps the way back to markdown a
 * short reference.
 */
import { Node, mergeAttributes } from '@tiptap/core'
import { EditorAttr } from '../../lib/markdown'

export const NoteImage = Node.create({
  name: 'noteImage',
  group: 'block',
  atom: true,
  draggable: true,
  selectable: true,

  addAttributes() {
    return {
      imageId: {
        default: '',
        parseHTML: (element) => element.getAttribute(EditorAttr.imageId) ?? '',
        renderHTML: (attributes) => ({ [EditorAttr.imageId]: String(attributes.imageId ?? '') }),
      },
      src: {
        default: null,
        parseHTML: (element) => element.getAttribute('src'),
        renderHTML: (attributes) => (attributes.src ? { src: String(attributes.src) } : {}),
      },
      alt: {
        default: '',
        parseHTML: (element) => element.getAttribute('alt') ?? '',
        renderHTML: (attributes) => ({ alt: String(attributes.alt ?? '') }),
      },
      width: {
        default: null,
        parseHTML: (element) => element.getAttribute('width'),
        renderHTML: (attributes) => (attributes.width ? { width: String(attributes.width) } : {}),
      },
      height: {
        default: null,
        parseHTML: (element) => element.getAttribute('height'),
        renderHTML: (attributes) => (attributes.height ? { height: String(attributes.height) } : {}),
      },
      missing: {
        default: false,
        parseHTML: (element) => element.hasAttribute(EditorAttr.missing),
        renderHTML: (attributes) => (attributes.missing ? { [EditorAttr.missing]: 'true' } : {}),
      },
    }
  },

  parseHTML() {
    return [{ tag: `img[${EditorAttr.imageId}]` }]
  },

  renderHTML({ HTMLAttributes }) {
    return ['img', mergeAttributes(HTMLAttributes, { class: 'note-image', draggable: 'false' })]
  },
})
