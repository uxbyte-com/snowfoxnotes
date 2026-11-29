/**
 * The lists of blocks as menu entries, so the toolbar and the handle of a
 * block offer the same ones.
 */
import type { Editor } from '@tiptap/core'
import { BLOCKS, type BlockDefinition, type DialogKind } from '../../lib/blocks'
import { t } from '../../lib/i18n'
import type { MenuEntry } from '../../ui/menu'

export function convertEntries(editor: Editor): MenuEntry[] {
  return [
    { type: 'title', label: t('Umwandeln in') },
    ...BLOCKS.filter((block) => !block.insertOnly).map<MenuEntry>((block) => ({
      type: 'item',
      label: block.label,
      icon: block.icon,
      checked: block.isActive(editor),
      onSelect: () => {
        block.apply(editor.chain().focus()).run()
      },
    })),
  ]
}

/** @param prepare runs first – for making room where the caret alone would not do. */
function insertEntry(
  block: BlockDefinition,
  editor: Editor,
  openDialog: (dialog: DialogKind) => void,
  prepare?: () => void,
): MenuEntry {
  return {
    type: 'item',
    label: block.label,
    icon: block.icon,
    onSelect: () => {
      prepare?.()
      if (block.opensDialog) openDialog(block.opensDialog)
      else block.apply(editor.chain().focus()).run()
    },
  }
}

export function insertEntries(editor: Editor, openDialog: (dialog: DialogKind) => void): MenuEntry[] {
  return BLOCKS.filter((block) => block.insertOnly).map((block) => insertEntry(block, editor, openDialog))
}

/** The last block of each group in the list of everything: text, lists, special blocks, the rest. */
const GROUP_ENDS = new Set(['heading3', 'datedTask', 'codeBlock'])

/**
 * Everything a new line can become, in the order of the slash menu.
 *
 * @param prepare makes the line, so closing the menu leaves nothing behind.
 */
export function addEntries(editor: Editor, openDialog: (dialog: DialogKind) => void, prepare: () => void): MenuEntry[] {
  return [
    { type: 'title', label: t('Hinzufügen') },
    ...BLOCKS.flatMap<MenuEntry>((block) => [
      insertEntry(block, editor, openDialog, prepare),
      ...(GROUP_ENDS.has(block.id) ? [{ type: 'separator' } as const] : []),
    ]),
  ]
}

/** The block at the caret. From the end of the list: in a quote the line is text too, but the quote says more. */
export function currentBlock(editor: Editor): BlockDefinition | undefined {
  return BLOCKS.filter((block) => !block.insertOnly)
    .reverse()
    .find((block) => block.isActive(editor))
}
