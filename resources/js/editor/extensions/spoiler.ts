/**
 * Blocks to reveal: a line that stays visible – a question, a title – and
 * content hidden until it is tapped open. Good for learning (question and
 * answer), solutions, long minutes.
 *
 * Opening is never saved: every time the note opens, everything is covered
 * again. Otherwise uncovering would change the note – a new version for each
 * look, and readers could not uncover at all.
 *
 * Stored as a collapsed Obsidian callout (`> [!spoiler]- Question`, see
 * lib/markdown), so the block survives the way to Obsidian and back.
 */
import type { Editor, Extensions } from '@tiptap/core'
import { Details, DetailsContent, DetailsSummary } from '@tiptap/extension-details'
import { t } from '../../lib/i18n'
import { iconElement } from '../../ui/dom'

export const SPOILER_CLASS = 'spoiler'

/**
 * A new block starts open: whoever writes the question goes on with the
 * answer – Enter in a covered one would leave the block instead.
 */
const OpenWhenMade = Details.extend({
  addCommands() {
    const made = this.parent?.()
    return {
      ...made,
      setDetails: () => (props) => {
        const done = made?.setDetails?.()(props) ?? false
        // The node view exists only once the step is in.
        if (done && props.dispatch) requestAnimationFrame(() => uncoverAtCaret(props.editor))
        return done
      },
    }
  },
})

export function spoilerExtensions(): Extensions {
  return [
    OpenWhenMade.configure({
      persist: false,
      HTMLAttributes: { class: SPOILER_CLASS },
      renderToggleButton: ({ element, isOpen }) => {
        if (!element.firstChild) {
          element.className = `${SPOILER_CLASS}__toggle`
          element.append(iconElement('chevronRight'))
        }
        element.setAttribute('aria-expanded', String(isOpen))
        element.setAttribute('aria-label', isOpen ? t('Wieder verdecken') : t('Aufdecken'))
      },
    }),
    DetailsSummary.configure({ HTMLAttributes: { 'data-placeholder': t('Frage oder Titel …') } }),
    DetailsContent,
  ]
}

export function uncoverAtCaret(editor: Editor): void {
  const { $from } = editor.state.selection
  for (let depth = $from.depth; depth > 0; depth--) {
    if ($from.node(depth).type.name !== 'details') continue
    const dom = editor.view.nodeDOM($from.before(depth))
    if (dom instanceof HTMLElement && !dom.classList.contains('is-open')) {
      dom.querySelector<HTMLButtonElement>(`:scope > .${SPOILER_CLASS}__toggle`)?.click()
    }
    return
  }
}
