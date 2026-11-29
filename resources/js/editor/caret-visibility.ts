/**
 * Keeps the caret above the on-screen keyboard (and above the toolbar that
 * docks to it on phones). Browsers scroll the caret into the layout viewport,
 * which the keyboard still covers.
 */
import type { Editor } from '@tiptap/core'
import { keyboardInset } from '../lib/viewport'
import { Selector } from '../lib/dom-contract'

const CARET_MARGIN = 14

export function keepCaretVisible(editor: Editor, bars: HTMLElement, scroller: HTMLElement): () => void {
  const bringIntoView = () => {
    if (editor.isDestroyed || !editor.isFocused) return
    const toolbar = bars.querySelector(Selector.editorToolbar)
    const fixed = toolbar !== null && getComputedStyle(toolbar).position === 'fixed'
    const inset = keyboardInset()
    if (!fixed && inset === 0) return
    const limit = (fixed && toolbar ? toolbar.getBoundingClientRect().top : window.innerHeight - inset) - CARET_MARGIN
    const caret = editor.view.coordsAtPos(editor.state.selection.head)
    const overflow = caret.bottom - limit
    if (overflow > 0) scroller.scrollTop += overflow
  }
  const schedule = () => window.requestAnimationFrame(bringIntoView)
  editor.on('selectionUpdate', schedule)
  editor.on('update', schedule)
  window.visualViewport?.addEventListener('resize', schedule)
  return () => {
    editor.off('selectionUpdate', schedule)
    editor.off('update', schedule)
    window.visualViewport?.removeEventListener('resize', schedule)
  }
}
