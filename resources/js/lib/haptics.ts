/**
 * Short vibrations as feedback to gestures – swipe, hold, delete.
 *
 * Android supports the Vibration API, Safari on iOS does not: there it stays
 * silent. So calling it is safe everywhere and needs no check at the call
 * site.
 */
export type HapticKind = 'tap' | 'select' | 'impact' | 'warn'

const PATTERNS: Record<HapticKind, number | number[]> = {
  /** A light tap, e.g. when a swipe locks in. */
  tap: 8,
  /** A choice was made – a menu opens, an entry is picked. */
  select: 14,
  /** An action fired, e.g. pinning. */
  impact: 22,
  /** Something disappears: trash, deleting for good. */
  warn: [16, 50, 24],
}

export function haptic(kind: HapticKind = 'tap'): void {
  if (typeof navigator === 'undefined' || typeof navigator.vibrate !== 'function') return
  try {
    navigator.vibrate(PATTERNS[kind])
  } catch {
    // Some browsers forbid vibrating without a user gesture – that is no error.
  }
}
