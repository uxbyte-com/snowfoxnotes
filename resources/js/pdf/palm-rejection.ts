/**
 * The palm must not trigger anything.
 *
 * When writing, the hand rests on the glass. To the operating system that is
 * a touch like any other: it stays, and after half a second "Copy / Look Up"
 * pops over the page – mid-sentence, and writing continues only after
 * dismissing it.
 *
 * `user-select: none` alone does not help; Safari decides about these menus
 * from the touch stream. Only who **rejects** the touch there is really rid of
 * it. That is what happens here – and only while a tool is selected:
 *
 * - **One finger** on the page does nothing while writing once the device has
 *   reported a stylus. No menu, no selection, no swipe. The palm is always
 *   this one finger. Where there is no stylus, the finger keeps drawing.
 * - **Two fingers** zoom and pan – but only when the stylus is not writing
 *   right now. A resting edge of the hand also reports two or three points;
 *   it can only be told apart by time, because nobody starts zooming
 *   mid-word.
 * - **The stylus** itself is never rejected, and it announces itself first:
 *   Safari says in the touch stream that it is a stylus, often before a
 *   pointer event arrives.
 * - **Whatever joins a writing stylus** is the hand – and is rejected without
 *   consulting the clock. A hand that is not rejected may scroll the page, and
 *   as soon as the device does that, it takes the touch away from the stylus.
 *   The stroke breaks off, mid-letter.
 * - **Buttons and comments** stay tappable.
 *
 * Whoever only reads gets everything back: one finger to scroll, the menu,
 * the selection.
 */
import { hasStylus, isStylusActive, isStylusTouch, markStylusActive } from '../lib/stylus'

/** Elements that may react to a touch even while writing. */
const INTERACTIVE = 'button, textarea, input, a, .pdf-comment'

export type TouchVerdict = 'stylus' | 'finger-draws' | 'zoom' | 'control' | 'reject'

/**
 * What does this touch mean?
 *
 * `started` are the points that just landed; `all` is everything on the glass.
 * The difference matters: when the hand joins the stylus, the stylus is in
 * `all` but not in `started` – and the hand is judged, not the stylus.
 */
function judgeTouch(
  started: Touch[],
  all: Touch[],
  target: Element | null,
  stylusKnown: boolean,
  stylusActive: boolean,
): TouchVerdict {
  if (started.some(isStylusTouch)) return 'stylus'
  if (target?.closest(INTERACTIVE)) return 'control'
  // The stylus is down – then everything that joins is the hand.
  if (all.some(isStylusTouch)) return 'reject'
  // While writing, **every** touch is the hand – even two or three at once.
  // Nobody starts a two-finger zoom mid-word.
  if (stylusActive) return 'reject'
  if (!stylusKnown) return 'finger-draws'
  if (all.length > 1) return 'zoom'
  return 'reject'
}

/**
 * Attaches the protection to a surface. `active` is asked on every touch – so
 * nothing needs re-attaching when the tool changes.
 */
export function palmRejection(element: HTMLElement, active: () => boolean): () => void {
  const onTouchStart = (event: TouchEvent) => {
    if (!active()) return
    const target = event.target instanceof Element ? event.target : null
    const all = Array.from(event.touches)
    const verdict = judgeTouch(Array.from(event.changedTouches), all, target, hasStylus(), isStylusActive())
    // The stylus announces itself – from now on every touch beside it is the palm.
    if (verdict === 'stylus') markStylusActive()
    if (verdict === 'reject' && event.cancelable) event.preventDefault()
  }

  // While the stylus writes, nothing scrolls the page – not even a hand that
  // was already down before and whose start therefore passed. The device must
  // not take the movement as a swipe: as soon as it does, it drops the stylus.
  const onTouchMove = (event: TouchEvent) => {
    if (!active() || !event.cancelable) return
    const all = Array.from(event.touches)
    if (all.some(isStylusTouch) || isStylusActive()) event.preventDefault()
  }

  element.addEventListener('touchstart', onTouchStart, { passive: false })
  element.addEventListener('touchmove', onTouchMove, { passive: false })
  return () => {
    element.removeEventListener('touchstart', onTouchStart)
    element.removeEventListener('touchmove', onTouchMove)
  }
}
