/**
 * What lies on top of a page: the ink and the comments.
 *
 * When reading, what was written belongs on the sheet just the same – only
 * nothing can be changed. The ink then lets every touch through; you scroll
 * and zoom as if it were not there. A page without annotations gets no layer
 * at all while reading, only once something lands on it.
 *
 * When writing, the ink is always there, because it accepts the strokes.
 */
import { addStroke, eraseAt, updateComment } from '../lib/annotations'
import type { AnnotationSync } from './annotation-sync'
import { Comments } from './comments'
import type { PageLayer } from './pages'
import { InkLayer, type InkMode, type InkTool } from './ink-layer'

export interface EditCallbacks {
  tool: () => InkTool
  onComment: (pageNumber: number, x: number, y: number) => void
  newCommentId: () => string | null
  onCommentClose: () => void
}

const READ_ONLY: InkTool = { mode: 'read', color: '#000', width: 0 }

export class AnnotationLayer implements PageLayer {
  private ink: InkLayer | null = null
  private readonly comments: Comments
  private width = 0
  private height = 0
  private active = false

  constructor(
    private readonly pageNumber: number,
    private readonly holder: HTMLElement,
    private readonly before: Node,
    private readonly sync: AnnotationSync,
    private readonly edit: EditCallbacks | null,
  ) {
    this.comments = new Comments(holder, {
      readOnly: edit === null,
      newCommentId: edit?.newCommentId,
      onText: (id, text) =>
        sync.change(pageNumber, (store, noteId) => updateComment(store, noteId, pageNumber, id, text)),
      onClose: edit?.onCommentClose,
    })
    if (edit) this.createInk()
  }

  resize(width: number, height: number): void {
    this.width = width
    this.height = height
    this.ink?.resize(width, height)
    this.showComments()
  }

  setActive(active: boolean): void {
    this.active = active
    this.ink?.setActive(active)
  }

  setMode(mode: InkMode): void {
    this.ink?.setMode(mode)
  }

  refresh(): void {
    const page = this.sync.page(this.pageNumber)
    if (!this.edit) {
      // While reading: a layer only as long as there is something to show.
      if (page.strokes.length > 0 && !this.ink) this.createInk()
      else if (page.strokes.length === 0 && this.ink) {
        this.ink.destroy()
        this.ink = null
      }
    }
    this.ink?.draw()
    this.showComments()
  }

  destroy(): void {
    this.ink?.destroy()
    this.ink = null
    this.comments.destroy()
  }

  private showComments(): void {
    if (this.width > 0) this.comments.refresh(this.sync.page(this.pageNumber).comments, this.width, this.height)
  }

  private createInk(): void {
    if (!this.edit && this.sync.page(this.pageNumber).strokes.length === 0) return
    const pageNumber = this.pageNumber
    const edit = this.edit
    this.ink = new InkLayer({
      data: () => this.sync.page(pageNumber),
      tool: edit ? edit.tool : () => READ_ONLY,
      onStroke: (stroke) =>
        this.sync.change(pageNumber, (store, noteId) => addStroke(store, noteId, pageNumber, stroke)),
      onErase: (x, y, radius) =>
        this.sync.change(pageNumber, (store, noteId) => eraseAt(store, noteId, pageNumber, x, y, radius)),
      onComment: (x, y) => edit?.onComment(pageNumber, x, y),
    })
    // Directly above the page image, below the comments.
    this.holder.insertBefore(this.ink.element, this.before)
    if (this.width > 0) this.ink.resize(this.width, this.height)
    this.ink.setActive(this.active)
  }
}
