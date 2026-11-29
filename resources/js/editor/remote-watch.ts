/**
 * Changes from elsewhere: every few seconds ask the server whether the note
 * moved on (another device, the assistant). If so and nothing is pending
 * here, reload it.
 */

const REMOTE_CHECK_MS = 15_000

export interface RemoteWatchOptions {
  fetchRevision: () => Promise<number>
  currentRevision: () => number
  isDirty: () => boolean
  reload: () => void
}

export function watchRemoteRevision(options: RemoteWatchOptions): () => void {
  const timer = window.setInterval(() => {
    if (document.hidden || options.isDirty()) return
    options
      .fetchRevision()
      .then((current) => {
        if (current > options.currentRevision() && !options.isDirty()) options.reload()
      })
      .catch(() => {
        // Next time again.
      })
  }, REMOTE_CHECK_MS)
  return () => window.clearInterval(timer)
}
