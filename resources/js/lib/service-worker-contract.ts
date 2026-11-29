/**
 * Names shared by the page and the service worker (`sw.ts`). The service
 * worker is built as one classic script without imports, so this module holds
 * plain constants only – the bundler inlines them.
 *
 * The cache names are a compatibility surface: existing installations hold
 * data under them.
 */

/** Prefix of the cache with the offline view; the app version follows. */
export const SHELL_CACHE_PREFIX = 'notizen-shell-'
/** Built files under `/build/` (content-hashed names). */
export const BUILD_CACHE = 'notizen-build'
/** Images, attachments and PDFs of notes made available offline. */
export const FILE_CACHE = 'notizen-dateien'

/** Message types the page posts to the service worker. */
export const WorkerMessage = {
  /** Fetch and keep the offline view and everything it needs. */
  cacheShell: 'cache-shell',
} as const
