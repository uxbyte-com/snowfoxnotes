/**
 * The help page: marks the chapter being read in the table of contents and
 * scrolls to a chapter on click (resources/views/livewire/help.blade.php).
 */
import type { AlpineThis } from '../types/alpine'

interface HelpPageRefs extends Record<string, HTMLElement | undefined> {
  content?: HTMLElement
}

interface HelpPageState {
  current: string
  init(this: This): void
  destroy(): void
  jump(this: This, id: string): void
}

type This = AlpineThis<HelpPageState, HelpPageRefs>

/** A chapter counts as "being read" once its top passes this line below the top edge. */
const READING_LINE = '-20% 0px -70% 0px'

export function helpPage(): HelpPageState {
  let observer: IntersectionObserver | null = null

  return {
    current: '',

    init() {
      const content = this.$refs.content
      if (!content) return
      const chapters = Array.from(content.querySelectorAll<HTMLElement>('[data-help-chapter]'))
      this.current = chapters[0]?.id ?? ''
      observer = new IntersectionObserver(
        (entries) => {
          for (const entry of entries) if (entry.isIntersecting) this.current = entry.target.id
        },
        { root: content, rootMargin: READING_LINE },
      )
      for (const chapter of chapters) observer.observe(chapter)
      // Opened with an anchor (/hilfe#pdfs): straight to that chapter.
      const requested = decodeURIComponent(window.location.hash.slice(1))
      if (requested) requestAnimationFrame(() => this.jump(requested))
    },

    destroy() {
      observer?.disconnect()
    },

    jump(id) {
      const target = this.$refs.content?.querySelector<HTMLElement>(`#${CSS.escape(id)}`)
      if (!target) return
      // Fold the inline table of contents first – folding it while scrolling would shift the target away.
      this.$refs.content?.querySelector<HTMLDetailsElement>('.help__toc-inline')?.removeAttribute('open')
      target.scrollIntoView({ behavior: 'smooth', block: 'start' })
      this.current = id
      history.replaceState(history.state, '', `#${id}`)
    },
  }
}
