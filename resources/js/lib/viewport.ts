/** Below this width the three columns stack instead of sitting side by side. */
export const COMPACT_QUERY = '(max-width: 860px)'

/** Smaller gaps are browser chrome (e.g. Safari's toolbar), not a keyboard. */
const MIN_KEYBOARD_HEIGHT = 90

/**
 * Phones, upright or sideways. Tablets are compact when upright too, but
 * keep room for the floating assistant button.
 */
export const PHONE_QUERY = '(max-width: 600px), (pointer: coarse) and (max-height: 500px)'

export function isCompact(): boolean {
  return window.matchMedia(COMPACT_QUERY).matches
}

/** Calls `apply` with whether `query` matches – right away and on every change. */
export function watchMedia(query: string, apply: (matches: boolean) => void): void {
  const media = window.matchMedia(query)
  apply(media.matches)
  media.addEventListener('change', () => apply(media.matches))
}

/**
 * How much of the screen the on-screen keyboard covers right now, in px.
 *
 * iOS does not shrink the layout but only moves the visible viewport – the
 * difference between both is the keyboard.
 */
export function keyboardInset(): number {
  const viewport = window.visualViewport
  if (!viewport) return 0
  const covered = window.innerHeight - viewport.height - viewport.offsetTop
  return covered > MIN_KEYBOARD_HEIGHT ? Math.round(covered) : 0
}

/**
 * Puts the keyboard height as `--kb-inset` on `<html>` and sets
 * `data-keyboard="open"` while it is up. That keeps the editor toolbar above
 * the keyboard in CSS.
 */
export function watchKeyboardInset(): void {
  const viewport = window.visualViewport
  if (!viewport) return
  const root = document.documentElement
  const apply = () => {
    const inset = keyboardInset()
    root.style.setProperty('--kb-inset', `${inset}px`)
    if (inset > 0) root.dataset.keyboard = 'open'
    else delete root.dataset.keyboard
  }
  apply()
  viewport.addEventListener('resize', apply)
  viewport.addEventListener('scroll', apply)
}
