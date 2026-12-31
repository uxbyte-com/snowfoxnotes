/**
 * Every custom event name used between modules, Blade and the server – in
 * one place, with its payload type.
 *
 * Two kinds of events exist:
 * - `AppEvent`: browser `CustomEvent`s dispatched on `window` or an element
 *   (`emit`/`listen`). Livewire also mirrors its global events onto `window`,
 *   so Blade can listen with `x-on:name.window` either way.
 * - `LivewireEvent`: Livewire events that reach `#[On('…')]` handlers on the
 *   PHP side and other Livewire components (`dispatchLivewire`/`listenLivewire`).
 *
 * The string values are a compatibility surface shared with Blade and PHP –
 * rename a constant freely, change a value only together with its other side.
 */

/** Progress report of one reading step, see `lib/pdf-text.ts` and the settings view. */
export interface PdfTextProgress {
  /** A file for this browser; `scan` lists the pages to recognise, empty means: read the text it carries. */
  local: { id: string; url: string; scan: number[] } | null
  /** The server has more to do itself. */
  more: boolean
  pending: number
  busy?: boolean
  error?: string
  finished: string[]
  done: number
  failed: number
}

/** What the drag-and-drop layer hands to the server when an item is dropped. */
export interface DndDropPayload {
  kind: string
  id: string
  zone: string
  edge: string
}

export type AssistMode = 'title' | 'summary' | 'labels'

export const AppEvent = {
  /** Open the find bar in the editor (no detail). */
  editorFind: 'editor-find',
  /** Ask the assistant for a title/summary/labels of the open note. */
  noteAssist: 'note-assist',
  /** Open or close the sidebar drawer on narrow screens. */
  drawer: 'drawer',
  /** A drag started (`kind` set) or ended (`kind` null). */
  dndState: 'dnd-state',
  /** Hovering long enough over an expandable row – bubbles from that row. */
  dndExpand: 'dnd-expand',
  /** An item was dropped; mirrored from the Livewire event of the same name. */
  dndDrop: 'dnd-drop',
  /** Which pane the compact layout shows. */
  pane: 'pane',
  /** Progress of the OCR pump. */
  pdfText: 'pdf-text',
  /** The PDF viewer scrolled to another page – bubbles from the `.pdf-host`. */
  pdfPageChanged: 'pdf-page-changed',
  /** Ask the PDF viewer to scroll to a page – dispatched on the `.pdf-host`. */
  pdfJump: 'pdf-jump',
  /** The self-update started; `from` is the version being replaced. */
  updateRunning: 'update-running',
  /** The server queued PDFs for OCR – start pumping. */
  pdfTextStart: 'pdf-text-start',
  /** "Neu → PDF": the list opens its file picker (it uploads into the folder it shows). */
  pickPdf: 'pick-pdf',
} as const

export type AppEventName = (typeof AppEvent)[keyof typeof AppEvent]

/** Detail carried by each `AppEvent`, keyed by event name. */
export interface AppEventDetail {
  'editor-find': undefined
  'note-assist': { mode: AssistMode }
  drawer: { open: boolean }
  'dnd-state': { kind: string | null }
  'dnd-expand': undefined
  'dnd-drop': DndDropPayload
  pane: { show: 'list' | 'editor' }
  'pdf-text': PdfTextProgress
  'pdf-page-changed': number
  'pdf-jump': number
  'update-running': { from: string }
  'pdf-text-start': undefined
  'pick-pdf': undefined
}

export interface EmitOptions {
  /** Where to dispatch; defaults to `window`. */
  target?: EventTarget
  /** Whether the event bubbles (only meaningful for element targets). */
  bubbles?: boolean
}

type EmitArgs<E extends AppEventName> = AppEventDetail[E] extends undefined
  ? [detail?: undefined, options?: EmitOptions]
  : [detail: AppEventDetail[E], options?: EmitOptions]

export function emit<E extends AppEventName>(name: E, ...args: EmitArgs<E>): void {
  const [detail, options] = args
  const target = options?.target ?? window
  target.dispatchEvent(new CustomEvent(name, { detail, bubbles: options?.bubbles ?? false }))
}

/** Listens for a typed `CustomEvent` and returns the function that stops listening. */
export function listen<E extends AppEventName>(
  name: E,
  handler: (detail: AppEventDetail[E], event: CustomEvent<AppEventDetail[E]>) => void,
  target: EventTarget = window,
): () => void {
  const wrapped = (event: Event): void => {
    const custom = event as CustomEvent<AppEventDetail[E]>
    handler(custom.detail, custom)
  }
  target.addEventListener(name, wrapped)
  return () => target.removeEventListener(name, wrapped)
}

export const LivewireEvent = {
  /** Open a note in the editor (optionally switching the list view first). */
  openNote: 'open-note',
  /** Select a list view: `all`, `folder:ID`, `tag:NAME`, `trash`, … */
  selectView: 'select-view',
  /** Create a note, optionally inside a folder. */
  createNote: 'create-note',
  /** Folders, labels or note placement changed – sidebar and list refresh. */
  treeChanged: 'tree-changed',
  /** A note was saved on the server. */
  noteSaved: 'note-saved',
  /** Title or labels moved a note's revision – the open editor takes it over. */
  noteRevision: 'note-revision',
  /** A note was trashed or deleted. */
  noteRemoved: 'note-removed',
  /** Mentions inbox changed. */
  inboxChanged: 'inbox-changed',
  /** Search all notes for a keyword. */
  searchNotes: 'search-notes',
  /** Expand a folder row in the sidebar. */
  expandFolder: 'expand-folder',
  /** OCR finished for the listed files. */
  pdfTextChanged: 'pdf-text-changed',
  /** The assistant edited a note – the editor reloads it if open. */
  assistantChangedNote: 'assistant-changed-note',
  /** Drag-and-drop finished on a zone. */
  dndDrop: 'dnd-drop',
  /** Compact layout: which pane to show. */
  pane: 'pane',
  /** Open or close the drawer. */
  drawer: 'drawer',
  /** Self-update started. */
  updateRunning: 'update-running',
  /** Start the OCR pump. */
  pdfTextStart: 'pdf-text-start',
  /** A change in a folder shared only for reading was refused (App\Livewire\Concerns\ReportsAccessDenied). */
  accessDenied: 'access-denied',
  /** Open who-sees-it for a top-level folder. */
  openSharing: 'open-sharing',
} as const

export type LivewireEventName = (typeof LivewireEvent)[keyof typeof LivewireEvent]

/** Named parameters of each Livewire event (`undefined` = none). */
export interface LivewireEventPayload {
  'open-note': { id: string; view?: string }
  'select-view': { view: string }
  'create-note': { folderId?: string } | undefined
  'tree-changed': undefined
  'note-saved': { id: string }
  'note-revision': { id: string; previous: number; revision: number }
  'note-removed': { id: string }
  'inbox-changed': undefined
  'search-notes': { query: string }
  'expand-folder': { id: string }
  'pdf-text-changed': { files: string[] }
  'assistant-changed-note': { id: string }
  'dnd-drop': DndDropPayload
  pane: { show: 'list' | 'editor' }
  drawer: { open: boolean }
  'update-running': { from: string }
  'pdf-text-start': undefined
  'access-denied': { message: string }
  'open-sharing': { id: string }
  'pick-pdf': undefined
}

type DispatchArgs<E extends LivewireEventName> = undefined extends LivewireEventPayload[E]
  ? [payload?: LivewireEventPayload[E]]
  : [payload: LivewireEventPayload[E]]

/**
 * Dispatches a global Livewire event. A no-op when Livewire is not loaded
 * (offline view), which matches the previous `window.Livewire?.dispatch` calls.
 */
export function dispatchLivewire<E extends LivewireEventName>(event: E, ...args: DispatchArgs<E>): void {
  const [payload] = args
  window.Livewire?.dispatch(event, payload as Record<string, unknown> | undefined)
}

/** Listens for a global Livewire event and returns the function that stops listening. */
export function listenLivewire<E extends LivewireEventName>(
  event: E,
  handler: (payload: LivewireEventPayload[E]) => void,
): () => void {
  if (!window.Livewire) return () => undefined
  return window.Livewire.on(event, (params) => handler(params as LivewireEventPayload[E]))
}
