/**
 * The version list of a note: one entry open at a time, and the page beneath
 * locked while the dialog stands (resources/views/livewire/note-editor/versions.blade.php).
 */
import { lockScroll } from '../lib/scroll-lock'
import type { AlpineThis } from '../types/alpine'

interface VersionsDialogState {
  /** Id of the version whose text is shown. */
  open: number | null
}

interface VersionsDialogMethods {
  init(this: This): void
  destroy(this: This): void
}

type This = AlpineThis<VersionsDialogState & VersionsDialogMethods>

export function versionsDialog(): VersionsDialogState & VersionsDialogMethods {
  let unlock: (() => void) | null = null

  return {
    open: null,

    init() {
      unlock = lockScroll('all')
    },

    destroy() {
      unlock?.()
      unlock = null
    },
  }
}
