/**
 * Images and attachments into the text: picked, pasted or dropped. Images are
 * downscaled and uploaded in one go, attachments in chunks.
 */
import type { Editor } from '@tiptap/core'
import { t } from '../lib/i18n'
import { startOcrIfPending } from '../lib/pdf-text'
import { uploadAttachment, uploadImage } from '../lib/upload'
import { fileUrl } from '../lib/urls'
import { h } from '../ui/dom'
import { errorMessage } from '../lib/errors'

export interface AttachmentsOptions {
  editor: () => Editor
  content: HTMLElement
  offline: boolean
  onBanner: (text: string | null) => void
}

export interface Attachments {
  pick(kind: 'image' | 'file'): void
  destroy(): void
}

const isImage = (file: File) => file.type.startsWith('image/')

export function createAttachments(options: AttachmentsOptions): Attachments {
  const { onBanner } = options
  const input = h('input', { type: 'file', class: 'visually-hidden' })
  document.body.append(input)

  async function insertImages(files: File[]): Promise<void> {
    for (const file of files) {
      try {
        onBanner(t('„:name“ wird hochgeladen …', { name: file.name }))
        const stored = await uploadImage(file)
        options
          .editor()
          .chain()
          .focus()
          .insertContent({
            type: 'noteImage',
            attrs: {
              imageId: stored.id,
              src: fileUrl(stored.id),
              alt: file.name.replace(/\.[^.]+$/, ''),
              width: stored.width,
              height: stored.height,
            },
          })
          .run()
        onBanner(null)
      } catch (error) {
        onBanner(errorMessage(error, t('Das Bild lässt sich nicht lesen.')))
      }
    }
  }

  async function insertAttachments(files: File[]): Promise<void> {
    for (const file of files) {
      try {
        const stored = await uploadAttachment(file, (share) =>
          onBanner(
            share >= 1
              ? null
              : t('„:name“ wird übertragen … :percent %', { name: file.name, percent: Math.round(share * 100) }),
          ),
        )
        onBanner(null)
        startOcrIfPending(stored)
        options
          .editor()
          .chain()
          .focus()
          .insertContent({
            type: 'noteFile',
            attrs: { fileId: stored.id, name: stored.name, size: stored.size, mime: stored.mime },
          })
          .run()
      } catch (error) {
        onBanner(errorMessage(error, t('Die Datei lässt sich nicht lesen.')))
      }
    }
  }

  const canInsert = () => options.editor().isEditable && !options.offline

  const onPaste = (event: ClipboardEvent) => {
    const images = Array.from(event.clipboardData?.files ?? []).filter(isImage)
    if (images.length === 0 || !canInsert()) return
    event.preventDefault()
    void insertImages(images)
  }
  const onDrop = (event: DragEvent) => {
    const dropped = Array.from(event.dataTransfer?.files ?? [])
    if (dropped.length === 0 || !canInsert()) return
    event.preventDefault()
    event.stopPropagation()
    void insertImages(dropped.filter(isImage))
    void insertAttachments(dropped.filter((file) => !isImage(file)))
  }
  options.content.addEventListener('paste', onPaste)
  options.content.addEventListener('drop', onDrop)

  return {
    pick(kind) {
      if (options.offline) {
        onBanner(t('Ohne Verbindung lassen sich keine Dateien hochladen.'))
        return
      }
      input.accept = kind === 'image' ? 'image/*' : ''
      input.multiple = true
      input.onchange = () => {
        const chosen = Array.from(input.files ?? [])
        input.value = ''
        if (kind === 'file') void insertAttachments(chosen)
        else void insertImages(chosen)
      }
      input.click()
    },
    destroy() {
      options.content.removeEventListener('paste', onPaste)
      options.content.removeEventListener('drop', onDrop)
      input.remove()
    },
  }
}
