/**
 * The workspace in the browser: which level is in front on phones, whether
 * the drawer is open, focus mode and keyboard shortcuts. The server decides
 * what is shown – this is only about showing it.
 */
import { LivewireEvent, dispatchLivewire } from '../lib/events'
import { QueryParam, queryParam } from '../lib/dom-contract'
import { canWrite } from '../lib/role'
import { COMPACT_QUERY, PHONE_QUERY, watchMedia } from '../lib/viewport'
import { prefs } from '../stores/prefs'
import type { AlpineThis } from '../types/alpine'
import { installEdgeGestures } from '../ui/edge-gestures'
import { openShortcuts } from '../ui/shortcuts'

type Pane = 'list' | 'editor'

/** A press on the scrim that moved further than this was a swipe, not a tap. */
const SCRIM_TAP_TOLERANCE = 10

interface WorkspaceState {
  compact: boolean
  /** Phones get no floating assistant button – see PHONE_QUERY. */
  phone: boolean
  pane: Pane
  drawer: boolean
  focus: boolean
  scrimPress: { x: number; y: number } | null
}

interface WorkspaceMethods {
  init(this: This): void
  showPane(this: This, to: Pane): void
  paneState(this: This, name: Pane): 'prev' | 'ahead' | null
  scrimDown(this: This, event: PointerEvent): void
  scrimUp(this: This, event: PointerEvent): void
  shortcuts(this: This, event: KeyboardEvent): void
}

type This = AlpineThis<WorkspaceState & WorkspaceMethods>

export function workspace(initial: { note: string }): WorkspaceState & WorkspaceMethods {
  return {
    compact: window.matchMedia(COMPACT_QUERY).matches,
    phone: window.matchMedia(PHONE_QUERY).matches,
    pane: initial.note ? 'editor' : 'list',
    drawer: false,
    focus: false,
    scrimPress: null,

    init() {
      watchMedia(COMPACT_QUERY, (matches) => {
        this.compact = matches
        if (!matches) this.drawer = false
      })
      watchMedia(PHONE_QUERY, (matches) => (this.phone = matches))
      // Back in the browser (or the swipe on phones) leads to the list once
      // the address no longer names a note.
      window.addEventListener('popstate', () => {
        if (!queryParam(QueryParam.note)) this.pane = 'list'
      })
      // A new account gets the tour – and with it counts as knowing what is new so far.
      // Everyone else sees, once, what an update brought (ui/whats-new.ts).
      if (!prefs.tourDone) {
        void import('../ui/tour').then(({ openTour }) =>
          openTour(() => {
            prefs.set('tourDone', true)
            void import('../ui/whats-new').then(({ LATEST_NEWS }) => prefs.set('newsSeen', LATEST_NEWS))
          }),
        )
      } else {
        void import('../ui/whats-new').then(({ showWhatsNew }) =>
          showWhatsNew(
            prefs.newsSeen,
            (view) => dispatchLivewire(LivewireEvent.selectView, { view }),
            (id) => prefs.set('newsSeen', id),
          ),
        )
      }
      installEdgeGestures(this.$el, {
        enabled: () => this.compact,
        canGoBack: () => this.pane === 'editor',
        drawerOpen: () => this.compact && this.drawer,
        onBack: () => this.showPane('list'),
        onOpenDrawer: () => (this.drawer = true),
        onCloseDrawer: () => (this.drawer = false),
      })
    },

    showPane(to) {
      this.pane = to
      if (to === 'editor') this.drawer = false
    },

    /** `data-hidden` of a level in the stack: "prev" lies right beneath, "ahead" waits on the right. */
    paneState(name) {
      if (!this.compact || name === this.pane) return null
      return name === 'list' ? 'prev' : 'ahead'
    },

    /** Tapping beside it closes the drawer – only on release, and only without swiping. */
    scrimDown(event) {
      this.scrimPress = { x: event.clientX, y: event.clientY }
    },

    scrimUp(event) {
      const start = this.scrimPress
      this.scrimPress = null
      if (!start) return
      if (Math.hypot(event.clientX - start.x, event.clientY - start.y) > SCRIM_TAP_TOLERANCE) return
      this.drawer = false
    },

    shortcuts(event) {
      if (event.key === 'Escape' && this.drawer) {
        this.drawer = false
        return
      }
      if (!event.metaKey && !event.ctrlKey) return
      const key = event.key.toLowerCase()
      if (key === 'n' && !event.shiftKey && canWrite()) {
        event.preventDefault()
        dispatchLivewire(LivewireEvent.createNote)
      } else if (key === 'f' && event.shiftKey) {
        // ⌘⇧F hides everything but the text.
        event.preventDefault()
        if (!this.compact) this.focus = !this.focus
      } else if (event.key === '/') {
        event.preventDefault()
        openShortcuts()
      }
    },
  }
}
