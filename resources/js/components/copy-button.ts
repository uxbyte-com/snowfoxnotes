/**
 * Copies the text of `x-ref="text"` and says so for a moment. Reading the
 * element (not an argument) keeps it right when the server re-renders the text.
 */
import type { AlpineThis } from '../types/alpine'

/** How long "Kopiert" stays. */
const CONFIRMATION_MS = 2000

interface CopyButtonState {
  copied: boolean
}

interface CopyButtonMethods {
  copy(this: This): void
}

type This = AlpineThis<CopyButtonState & CopyButtonMethods>

export function copyButton(): CopyButtonState & CopyButtonMethods {
  let timer: number | undefined

  return {
    copied: false,

    copy() {
      void navigator.clipboard?.writeText(this.$refs.text?.textContent?.trim() ?? '')
      this.copied = true
      window.clearTimeout(timer)
      timer = window.setTimeout(() => (this.copied = false), CONFIRMATION_MS)
    },
  }
}
