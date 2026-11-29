/**
 * Typing labels into a note: Enter, comma or space adds the label, Backspace
 * in the empty field removes the last one (resources/views/components/tag-field.blade.php).
 */
import { ElementData } from '../lib/dom-contract'
import type { AlpineThis } from '../types/alpine'

/** Keys that finish a label. */
const SEPARATORS = new Set(['Enter', ',', ' '])

interface TagFieldState {
  draft: string
}

interface TagFieldMethods {
  commit(this: This): void
  keydown(this: This, event: KeyboardEvent): void
}

type This = AlpineThis<TagFieldState & TagFieldMethods>

/**
 * The note's last label is read from the root's `data-last-tag` at key time:
 * Livewire updates attributes on every render, while `x-data` arguments are
 * evaluated only once.
 */
export function tagField(): TagFieldState & TagFieldMethods {
  return {
    draft: '',

    commit() {
      if (this.draft.trim()) void this.$wire.call('addTag', this.draft)
      this.draft = ''
    },

    keydown(event) {
      if (SEPARATORS.has(event.key)) {
        event.preventDefault()
        this.commit()
      } else if (event.key === 'Backspace' && !this.draft) {
        const lastTag = this.$root.dataset[ElementData.lastTag]
        if (lastTag) void this.$wire.call('removeTag', lastTag)
      }
    },
  }
}
