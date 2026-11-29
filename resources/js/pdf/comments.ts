/**
 * Pinned comments on a PDF page.
 *
 * Collapsed, one is a small marker at the spot it belongs to – a box in the
 * middle of the text would cover what it is about. Tapped, it expands. If it
 * stays empty it disappears again: an empty comment is no comment.
 *
 * The markers are **reused** on refresh, not rebuilt: otherwise an expanded
 * comment would lose its field mid-typing as soon as a stroke lands somewhere
 * on the same page.
 */
import { t } from '../lib/i18n'
import type { Comment } from '../lib/annotations'
import { h, iconElement } from '../ui/dom'

interface CommentView {
  comment: Comment
  element: HTMLDivElement
  marker: HTMLButtonElement
  box: HTMLDivElement | null
  expanded: boolean
  /** The text in the field – written only when collapsing. */
  text: string
}

export interface CommentsOptions {
  /** While reading: expanding yes, changing no. */
  readOnly: boolean
  newCommentId?: () => string | null
  onText?: (id: string, text: string) => void
  onClose?: () => void
}

export class Comments {
  private readonly views = new Map<string, CommentView>()

  constructor(
    private readonly holder: HTMLElement,
    private readonly options: CommentsOptions,
  ) {}

  refresh(comments: Comment[], width: number, height: number): void {
    const stale = new Set(this.views.keys())
    for (const comment of comments) {
      stale.delete(comment.id)
      let view = this.views.get(comment.id)
      if (!view) {
        view = this.build(comment)
        this.views.set(comment.id, view)
        this.holder.append(view.element)
        if (!this.options.readOnly && this.options.newCommentId?.() === comment.id) this.expand(view)
      }
      view.comment = comment
      if (!view.expanded) view.text = comment.text
      view.element.style.left = `${comment.x * width}px`
      view.element.style.top = `${comment.y * height}px`
      view.marker.title = comment.text || t('Kommentar')
      view.marker.setAttribute(
        'aria-label',
        comment.text ? t('Kommentar: :text', { text: comment.text }) : t('Leerer Kommentar'),
      )
    }
    for (const id of stale) {
      this.views.get(id)?.element.remove()
      this.views.delete(id)
    }
  }

  destroy(): void {
    for (const view of this.views.values()) view.element.remove()
    this.views.clear()
  }

  private build(comment: Comment): CommentView {
    const marker = h('button', { type: 'button', class: 'pdf-comment__marker' }, iconElement('comment'))
    const element = h('div', { class: 'pdf-comment' }, marker)
    const view: CommentView = { comment, element, marker, box: null, expanded: false, text: comment.text }

    // Tapping the marker while the field is open closes the field on blur
    // already – the click that follows must not reopen it right away.
    let wasOpen = false
    marker.addEventListener('pointerdown', () => {
      wasOpen = view.expanded
    })
    marker.addEventListener('click', () => {
      if (wasOpen || view.expanded) this.collapse(view)
      else this.expand(view)
      wasOpen = false
    })
    return view
  }

  private expand(view: CommentView): void {
    if (view.expanded) return
    view.expanded = true
    view.element.classList.add('pdf-comment--open')

    if (this.options.readOnly) {
      view.box = h(
        'div',
        { class: 'pdf-comment__box' },
        h('p', { class: 'pdf-comment__field pdf-comment__field--read' }, view.comment.text || t('Leerer Kommentar')),
      )
      view.element.append(view.box)
      return
    }

    const field = h('textarea', { class: 'pdf-comment__field', rows: 3, placeholder: t('Notiz zu dieser Stelle …') })
    field.value = view.text
    field.addEventListener('input', () => {
      view.text = field.value
    })
    field.addEventListener('blur', () => this.collapse(view))
    field.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        // Close only the field – not the whole writing view.
        event.preventDefault()
        event.stopPropagation()
        this.collapse(view)
      }
    })
    view.box = h('div', { class: 'pdf-comment__box' }, field)
    view.element.append(view.box)
    requestAnimationFrame(() => {
      if (field.isConnected) field.focus()
    })
  }

  private collapse(view: CommentView): void {
    if (!view.expanded) return
    view.expanded = false
    view.element.classList.remove('pdf-comment--open')
    const box = view.box
    view.box = null
    box?.remove()
    if (this.options.readOnly) return
    this.options.onClose?.()
    // Changed – or left empty: an empty comment disappears again.
    const text = view.text
    if (text !== view.comment.text || !text.trim()) this.options.onText?.(view.comment.id, text)
  }
}
