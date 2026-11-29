/**
 * Every server endpoint the browser calls outside Livewire, in one place.
 *
 * Paths are relative to the app root; pass them through `url()` (or the
 * `lib/http.ts` helpers, which do that) before fetching. `routes/web.php` is
 * the counterpart – change both together.
 */
const encode = encodeURIComponent

export const Endpoint = {
  appVersion: 'version',
  serviceWorker: 'sw.js',
  /** Liveness probe (Laravel's health route). */
  health: 'up',
  /** The preferences that follow the account (stores/prefs.ts). */
  preferences: 'preferences',

  fileStore: 'files',
  fileBegin: 'files/begin',
  file: (id: string) => `files/${encode(id)}`,
  fileChunk: (id: string, offset: number) => `files/${encode(id)}/chunk?offset=${offset}`,
  fileStatus: (id: string) => `files/${encode(id)}/status`,

  noteMarkdown: (id: string) => `notes/${encode(id)}/markdown`,
  notesMarkdown: (ids: string[]) => `notes/markdown?ids=${encode(ids.join(','))}`,
  notesPrint: (ids: string[]) => `notes/print?ids=${encode(ids.join(','))}`,
  annotations: (noteId: string) => `notes/${encode(noteId)}/annotations`,
  annotationPage: (noteId: string, page: number) => `notes/${encode(noteId)}/annotations/${page}`,

  offlinePackage: 'offline/package',
  offlineScope: 'offline/scope',
  offlineSync: 'offline/sync',

  ocrStep: 'ocr/step',
  ocrPages: (id: string) => `ocr/${encode(id)}/pages`,

  /** The morning reminder (lib/push.ts, sw.ts): what to show, trying it out, push on this device. */
  reminder: 'reminder',
  reminderTest: 'reminder/test',
  push: 'push',

  assistantChat: 'assistant/chat',
  assistantQuick: 'assistant/quick',
  assistantTranscribe: 'assistant/transcribe',
} as const

/** Page URLs – user-visible, therefore German and stable. */
export const Page = {
  home: '',
  settingsSection: (section: string) => `einstellungen?bereich=${encode(section)}`,
} as const
