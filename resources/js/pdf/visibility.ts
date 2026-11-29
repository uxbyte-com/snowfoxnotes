/**
 * Which page is currently in view?
 *
 * Computed, not reported: with one `IntersectionObserver` per page several
 * fired at once on the first build – each with its still-estimated height –
 * and the last report won. Then "2 von 6" stood above page 1.
 *
 * Here the center of the viewport decides: the page covering it is the
 * current one. Computed in the rhythm of the frame, not on every scroll event.
 */
export interface PageObserver {
  /** Recompute on the next frame (after layout changes). */
  compute: () => void
  stop: () => void
}

/** Calls `onPage` only when the visible page really changes. */
export function observePage(scroller: HTMLElement, onPage: (page: number) => void): PageObserver {
  let frame: number | undefined
  let last = 0

  const compute = () => {
    frame = undefined
    const box = scroller.getBoundingClientRect()
    const center = box.top + box.height / 2
    let found = 1
    for (const child of scroller.querySelectorAll<HTMLElement>('[data-page]')) {
      const rect = child.getBoundingClientRect()
      if (rect.top <= center) found = Number(child.dataset.page) || found
      else break
    }
    if (found !== last) {
      last = found
      onPage(found)
    }
  }

  const schedule = () => {
    if (frame === undefined) frame = requestAnimationFrame(compute)
  }

  scroller.addEventListener('scroll', schedule, { passive: true })
  window.addEventListener('resize', schedule)
  return {
    compute: schedule,
    stop: () => {
      if (frame !== undefined) cancelAnimationFrame(frame)
      scroller.removeEventListener('scroll', schedule)
      window.removeEventListener('resize', schedule)
    },
  }
}

/** How often and how fast the jump re-checks while page heights settle. */
const JUMP_ATTEMPTS = 6
const JUMP_RETRY_MS = 120
/** Within this many pixels the target counts as reached. */
const JUMP_TOLERANCE = 4

/**
 * Jump to a page – even while heights are still unknown.
 *
 * When opening, no page knows its true size yet; a single jump therefore
 * regularly landed on page 1. So it re-checks until the page really sits at
 * the top or patience runs out.
 *
 * Returns a function that cancels the re-checking.
 */
export function jumpToPage(scroller: HTMLElement | null, page: number, attempts = JUMP_ATTEMPTS): () => void {
  if (!scroller || page <= 1) return () => undefined
  let remaining = attempts
  let timer: number | undefined

  const attempt = () => {
    const target = scroller.querySelector<HTMLElement>(`[data-page="${page}"]`)
    if (target) {
      const box = scroller.getBoundingClientRect()
      const rect = target.getBoundingClientRect()
      const distance = rect.top - box.top
      if (Math.abs(distance) < JUMP_TOLERANCE) return
      scroller.scrollTop += distance
    }
    remaining -= 1
    if (remaining > 0) timer = window.setTimeout(attempt, JUMP_RETRY_MS)
  }

  attempt()
  return () => window.clearTimeout(timer)
}
