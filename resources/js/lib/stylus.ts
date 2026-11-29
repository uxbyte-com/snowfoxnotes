/**
 * Is a stylus in play on this device?
 *
 * The answer is per device, not per page: whoever has written with a stylus
 * once does not want to suddenly draw with a finger afterwards – not on page
 * 40, not in another document either.
 *
 * Lives in its own module because two places depend on it: the layer that
 * draws and the palm-rejection logic.
 *
 * The answer survives closing the app: otherwise the very first touch after
 * every start would be unprotected again – and when writing, the first touch
 * is almost always the palm, not the tip.
 */

/** Device-persisted key – the literal must not change. */
const STORAGE_KEY = 'notizen:stift'
const STORAGE_YES = 'ja'

let seen: boolean | null = null

export function hasStylus(): boolean {
  if (seen === null) {
    try {
      seen = localStorage.getItem(STORAGE_KEY) === STORAGE_YES
    } catch {
      // Without storage only what happens in this session counts.
      seen = false
    }
  }
  return seen
}

function rememberStylus(): void {
  if (hasStylus()) return
  seen = true
  try {
    localStorage.setItem(STORAGE_KEY, STORAGE_YES)
  } catch {
    // Fine: the stylus is known for this session anyway.
  }
}

/**
 * When was the stylus last at work?
 *
 * The palm is not always a single touch: a resting hand reports two or three
 * points depending on its position, and those could not be told apart from a
 * deliberate two-finger zoom. The difference is time – whoever wants to zoom
 * is not writing right now.
 */
let lastStylusAt = 0

/** For this long after the last stylus contact every touch counts as the palm. */
const STYLUS_WINDOW_MS = 2000

/** The stylus is moving right now – remember it and start the clock. */
export function markStylusActive(): void {
  lastStylusAt = Date.now()
  rememberStylus()
}

export function isStylusActive(now = Date.now()): boolean {
  return now - lastStylusAt < STYLUS_WINDOW_MS
}

/**
 * Is this touch the stylus?
 *
 * Safari reveals it in the touch stream (`touchType`) even before a pointer
 * event reports the stylus. That matters when the palm lands first – and it
 * almost always does.
 */
export function isStylusTouch(touch: Touch): boolean {
  return (touch as Touch & { touchType?: string }).touchType === 'stylus'
}
