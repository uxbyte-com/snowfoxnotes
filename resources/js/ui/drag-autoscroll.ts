/**
 * Scrolling while dragging: a `[data-dnd-scroll]` container moves while the
 * pointer rests near its upper or lower edge – faster the closer it gets.
 */

const AUTOSCROLL_MARGIN = 48
const AUTOSCROLL_SPEED = 16

export class AutoScroll {
  private speed = 0
  private container: HTMLElement | null = null
  private frame: number | undefined

  update(x: number, y: number): void {
    const container = document.elementFromPoint(x, y)?.closest<HTMLElement>('[data-dnd-scroll]') ?? null
    if (!container) {
      this.stop()
      return
    }
    const rect = container.getBoundingClientRect()
    let speed = 0
    if (y < rect.top + AUTOSCROLL_MARGIN) {
      speed = -AUTOSCROLL_SPEED * Math.min(1, (rect.top + AUTOSCROLL_MARGIN - y) / AUTOSCROLL_MARGIN)
    } else if (y > rect.bottom - AUTOSCROLL_MARGIN) {
      speed = AUTOSCROLL_SPEED * Math.min(1, (y - (rect.bottom - AUTOSCROLL_MARGIN)) / AUTOSCROLL_MARGIN)
    }
    this.container = container
    const idle = this.speed === 0
    this.speed = speed
    if (speed !== 0 && idle) this.frame = requestAnimationFrame(this.step)
  }

  stop(): void {
    this.speed = 0
    this.container = null
    if (this.frame !== undefined) cancelAnimationFrame(this.frame)
    this.frame = undefined
  }

  private readonly step = (): void => {
    if (!this.container || this.speed === 0) {
      this.frame = undefined
      return
    }
    this.container.scrollTop += this.speed
    this.frame = requestAnimationFrame(this.step)
  }
}
