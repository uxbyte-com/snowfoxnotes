/**
 * Shared shape of the "/" and "@" suggestion extensions: the extension only
 * reports its state; the SuggestMenu (editor/ui/suggest-menu.ts) renders it.
 */
export interface SuggestState<T> {
  items: T[]
  query: string
  rect: DOMRect | null
  /** Applies the chosen item and removes the typed trigger text. */
  select: (item: T) => void
}

/** The props TipTap's Suggestion utility hands to `render()` callbacks. */
export interface SuggestionRenderProps<T> {
  items: T[]
  query: string
  clientRect?: (() => DOMRect | null) | null
  command: (item: T) => void
}

export function forwardSuggestionState<T>(
  onStateChange: (state: SuggestState<T> | null) => void,
  keyHandler: (event: KeyboardEvent) => boolean,
) {
  return () => {
    const publish = (props: SuggestionRenderProps<T>) =>
      onStateChange({
        items: props.items,
        query: props.query,
        rect: props.clientRect?.() ?? null,
        select: props.command,
      })
    return {
      onStart: publish,
      onUpdate: publish,
      onKeyDown: ({ event }: { event: KeyboardEvent }) => keyHandler(event),
      onExit: () => onStateChange(null),
    }
  }
}
