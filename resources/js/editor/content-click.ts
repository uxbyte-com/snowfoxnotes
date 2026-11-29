/**
 * Clicks inside the text that do more than place the caret: images open
 * large, diagrams open their dialog, attachments open the file, note links
 * open the note, the day of a task opens the day picker, a mentioned person the
 * choice of whom to call instead.
 */
import { t } from '../lib/i18n'
import { EditorAttr } from '../lib/markdown'
import { DATE_TOKEN_CLASS } from './extensions/date-tokens'
import { fileUrl } from '../lib/urls'
import { viewImage } from '../ui/image-viewer'

export interface ContentClickHandlers {
  editable: () => boolean
  editDiagram: (pos: number, source: string) => void
  /** A click on a marked day – the picker changes or removes it. */
  editDay: () => void
  /** A click on a mention – `pos` is its node, `element` where the menu opens. */
  editMention: (pos: number, element: Element) => void
  openNote: (id: string) => void
  onBanner: (text: string | null) => void
}

/**
 * Returns true when the click was handled. `target` is an `Element`, not an
 * `HTMLElement`: a tap on a rendered diagram lands on its SVG.
 */
export function handleContentClick(target: Element | null, nodePos: number, handlers: ContentClickHandlers): boolean {
  // An image at column width is hard to see – tapping shows it large.
  const image = target?.closest(`img[${EditorAttr.imageId}]`)
  if (image) {
    viewImage(
      image.getAttribute('src') ?? fileUrl(image.getAttribute(EditorAttr.imageId) ?? ''),
      image.getAttribute('alt') ?? '',
    )
    return true
  }
  const diagram = target?.closest(`[${EditorAttr.diagram}]`)
  if (diagram && handlers.editable()) {
    handlers.editDiagram(nodePos, diagram.getAttribute(EditorAttr.diagram) ?? '')
    return true
  }
  const mention = target?.closest(`a[${EditorAttr.person}]`)
  if (mention && handlers.editable()) {
    handlers.editMention(nodePos, mention)
    return true
  }
  if (target?.closest(`.${DATE_TOKEN_CLASS}`) && handlers.editable()) {
    handlers.editDay()
    return true
  }
  const attachment = target?.closest(`a[${EditorAttr.fileId}]`)
  if (attachment) {
    if (attachment.hasAttribute(EditorAttr.missing)) handlers.onBanner(t('Diese Datei gibt es nicht mehr.'))
    else window.open(fileUrl(attachment.getAttribute(EditorAttr.fileId) ?? ''), '_blank', 'noopener')
    return true
  }
  const link = target?.closest(`a[${EditorAttr.noteId}]`)
  const noteId = link?.getAttribute(EditorAttr.noteId)
  if (!link || !noteId) return false
  if (link.hasAttribute(EditorAttr.missing)) handlers.onBanner(t('Die verlinkte Notiz gibt es nicht mehr.'))
  else handlers.openNote(noteId)
  return true
}
