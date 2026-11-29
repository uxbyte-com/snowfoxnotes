/**
 * What Blade templates may call from inline Alpine expressions
 * (`NotesApp.menus.note(...)`). Everything else stays module-private.
 */
import { menus, actions } from './ui/menus'
import { viewImage } from './ui/image-viewer'
import { longPress } from './lib/gestures'
import { AppEvent, LivewireEvent, dispatchLivewire, emit } from './lib/events'

export interface NotesAppBridge {
  menus: typeof menus
  actions: typeof actions
  longPress: typeof longPress
  /** Select a list view – straight to the workspace, without a detour through the sidebar. */
  select(view: string): void
  /** Show an image large – with the way to its note when one belongs to it. */
  viewImage(src: string, alt?: string, noteId?: string | null): void
}

export function createBridge(): NotesAppBridge {
  return {
    menus,
    actions,
    longPress,
    select(view) {
      dispatchLivewire(LivewireEvent.selectView, { view })
      emit(AppEvent.drawer, { open: false })
    },
    viewImage(src, alt = '', noteId = null) {
      viewImage(src, alt, noteId ? () => dispatchLivewire(LivewireEvent.openNote, { id: noteId }) : undefined)
    },
  }
}
