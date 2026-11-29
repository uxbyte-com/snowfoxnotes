/**
 * Renaming a folder in place: Enter saves, Escape cancels, leaving the field
 * saves too – but only once, even though Enter also blurs the field.
 */
import type { AlpineThis } from '../types/alpine'

interface RenameInputState {
  done: boolean
}

interface RenameInputMethods {
  init(this: This): void
  submit(this: This): void
  cancel(this: This): void
  blur(this: This): void
}

type This = AlpineThis<RenameInputState & RenameInputMethods>

export function renameInput(folderId: string): RenameInputState & RenameInputMethods {
  return {
    done: false,

    init() {
      void this.$nextTick(() => {
        const input = this.$el as HTMLInputElement
        input.focus()
        input.select()
      })
    },

    submit() {
      this.done = true
      void this.$wire.call('rename', folderId, (this.$el as HTMLInputElement).value)
    },

    cancel() {
      this.done = true
      void this.$wire.set('renaming', null)
    },

    blur() {
      if (!this.done) void this.$wire.call('rename', folderId, (this.$el as HTMLInputElement).value)
    },
  }
}
