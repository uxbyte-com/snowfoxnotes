/**
 * Small helpers for asynchronous UI code: ignore stale responses, delay bursts.
 */

/**
 * Tracks the latest of several overlapping asynchronous runs. Each `start()`
 * returns a function that tells whether that run is still the newest one.
 */
export function latest(): { start(): () => boolean } {
  let current = 0
  return {
    start() {
      const mine = ++current
      return () => mine === current
    },
  }
}

export function debounce<Args extends unknown[]>(
  fn: (...args: Args) => void,
  ms: number,
): ((...args: Args) => void) & { cancel(): void } {
  let timer: number | undefined
  const debounced = (...args: Args): void => {
    window.clearTimeout(timer)
    timer = window.setTimeout(() => fn(...args), ms)
  }
  debounced.cancel = () => window.clearTimeout(timer)
  return debounced
}

export function sleep(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}
