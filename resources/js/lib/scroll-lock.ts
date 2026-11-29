/**
 * Locks interaction beneath a layer in the foreground.
 *
 * One attribute on `<html>` flips three levers in the stylesheet at once: no
 * touches, no swipe gestures (`touch-action`) and no scrolling surfaces
 * (`overflow`). Which of them takes effect does not matter – one does.
 *
 * `app` locks only the columns (for the assistant panel beside them), `all`
 * everything beneath (for dialogs on top of everything).
 */
export type LockScope = 'app' | 'all'

/** Number of active locks per scope – layers can stack. */
const activeLocks: Record<LockScope, number> = { app: 0, all: 0 }

function applyLocks(): void {
  const root = document.documentElement
  if (activeLocks.all > 0) root.dataset.locked = 'all'
  else if (activeLocks.app > 0) root.dataset.locked = 'app'
  else delete root.dataset.locked
}

/**
 * Drops every lock. For a page change by `wire:navigate`: the new body no
 * longer holds the dialogs that would have released them, and a lock left
 * behind would freeze the whole app.
 */
export function releaseAllLocks(): void {
  activeLocks.app = 0
  activeLocks.all = 0
  applyLocks()
}

/** Applies the lock and returns the function that releases it (idempotent). */
export function lockScroll(scope: LockScope): () => void {
  activeLocks[scope] += 1
  applyLocks()
  let released = false
  return () => {
    if (released) return
    released = true
    activeLocks[scope] = Math.max(0, activeLocks[scope] - 1)
    applyLocks()
  }
}
