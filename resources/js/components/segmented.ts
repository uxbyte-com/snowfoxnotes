/**
 * Arrow keys in a segmented control, as in any radio group: Left/Up picks the
 * previous choice, Right/Down the next one.
 */
import type { AlpineThis } from '../types/alpine'

const STEPS: Record<string, number> = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }

interface SegmentedMethods {
  keydown(this: This, event: KeyboardEvent): void
}

type This = AlpineThis<SegmentedMethods>

export function segmented(): SegmentedMethods {
  return {
    keydown(event) {
      const step = STEPS[event.key]
      if (step === undefined) return
      const options = Array.from(this.$el.querySelectorAll<HTMLButtonElement>('[role="radio"]:not(:disabled)'))
      const current = options.findIndex((option) => option === document.activeElement)
      const next = options[(current + step + options.length) % options.length]
      if (current < 0 || !next) return
      event.preventDefault()
      next.focus()
      next.click()
    },
  }
}
