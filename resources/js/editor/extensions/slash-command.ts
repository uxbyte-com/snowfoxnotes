/**
 * Typing "/" while writing opens the block picker. The extension only reports
 * its state – SuggestMenu renders it.
 */
import { Extension, type Range } from '@tiptap/core'
import { PluginKey } from '@tiptap/pm/state'
import Suggestion from '@tiptap/suggestion'
import { searchBlocks, type BlockDefinition, type DialogKind } from '../../lib/blocks'
import { forwardSuggestionState, type SuggestState } from './suggestion-state'

export type SlashState = SuggestState<BlockDefinition>

export interface SlashOptions {
  onStateChange: (state: SlashState | null) => void
  onRequestDialog: (dialog: DialogKind) => void
  /**
   * Keyboard handling of the menu; true = key consumed.
   *
   * Deliberately a function and not a `{ current }` object: TipTap merges
   * options with `mergeDeep`, which **copies** plain objects. A ref passed in
   * here would arrive as a snapshot – later changes would never reach the
   * extension. Functions are kept by reference.
   */
  keyHandler: (event: KeyboardEvent) => boolean
}

/** A key of its own – otherwise the mechanics collide with the mention suggestion. */
const slashPluginKey = new PluginKey('slashCommandSuggestion')

export const SlashCommand = Extension.create<SlashOptions>({
  name: 'slashCommand',

  addOptions() {
    return { onStateChange: () => undefined, onRequestDialog: () => undefined, keyHandler: () => false }
  },

  addProseMirrorPlugins() {
    const options = this.options
    const editor = this.editor
    return [
      Suggestion<BlockDefinition>({
        pluginKey: slashPluginKey,
        editor,
        char: '/',
        allowSpaces: false,
        startOfLine: false,
        items: ({ query }) => searchBlocks(query),
        command: ({ range, props }: { range: Range; props: BlockDefinition }) => {
          if (props.opensDialog) {
            editor.chain().focus().deleteRange(range).run()
            options.onRequestDialog(props.opensDialog)
            return
          }
          props.apply(editor.chain().focus().deleteRange(range)).run()
        },
        render: forwardSuggestionState<BlockDefinition>(options.onStateChange, options.keyHandler),
      }),
    ]
  },
})
