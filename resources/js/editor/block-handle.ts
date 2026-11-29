/**
 * The handle left of the hovered block. "+" adds something below it and offers
 * what "/" offers. The grip changes the block itself (and drags it – that part
 * is the DragHandle extension). Undo and the like stay in the toolbar.
 */
import type { Editor } from '@tiptap/core'
import type { Node as ProseMirrorNode } from '@tiptap/pm/model'
import type { DialogKind } from '../lib/blocks'
import { t } from '../lib/i18n'
import { h, iconElement } from '../ui/dom'
import { openMenuBelow, type MenuEntry } from '../ui/menu'
import { addEntries, convertEntries } from './ui/block-entries'
import { textTools, type Tool } from './ui/toolbar'

/** What DragHandle reports about the block under the pointer. */
export interface HoveredBlock {
  node: ProseMirrorNode | null
  pos: number
}

export interface BlockHandle {
  element: HTMLDivElement
  /** Called by the DragHandle extension whenever the hovered block changes. */
  onNodeChange(data: { node: ProseMirrorNode | null; pos?: number }): void
  attach(editor: Editor, openDialog: (dialog: DialogKind) => void): void
}

function toolEntry(tool: Tool): MenuEntry {
  return {
    type: 'item',
    label: tool.label,
    icon: tool.icon,
    checked: tool.active?.(),
    disabled: tool.enabled ? !tool.enabled() : false,
    onSelect: tool.run,
  }
}

export function createBlockHandle(): BlockHandle {
  let hovered: HoveredBlock = { node: null, pos: 0 }
  const plus = h(
    'button',
    {
      type: 'button',
      class: 'block-handle__button',
      title: t('Block darunter einfügen'),
      'aria-label': t('Block darunter einfügen'),
    },
    iconElement('plus'),
  )
  const grip = h(
    'button',
    {
      type: 'button',
      class: 'block-handle__button block-handle__button--grip',
      title: t('Block bearbeiten oder ziehen'),
      'aria-label': t('Block bearbeiten oder ziehen'),
    },
    iconElement('grip'),
  )
  const element = h('div', { class: 'block-handle' }, plus, grip)
  // Visible only once the pointer is over a block – the extension shows it itself.
  element.style.visibility = 'hidden'

  return {
    element,
    onNodeChange(data) {
      hovered = { node: data.node, pos: data.pos ?? 0 }
    },
    attach(editor, openDialog) {
      /** An empty line below the block, with the caret in it. */
      const lineBelow = (block: HoveredBlock & { node: ProseMirrorNode }) => {
        const target = block.pos + block.node.nodeSize
        editor
          .chain()
          .focus()
          .insertContentAt(target, { type: 'paragraph' })
          .setTextSelection(target + 1)
          .run()
      }

      const blockEntries = ({ node, pos }: HoveredBlock & { node: ProseMirrorNode }): MenuEntry[] => {
        const end = pos + node.nodeSize
        return [
          ...convertEntries(editor),
          { type: 'separator' },
          // Code blocks, images and the like take no formatting.
          ...(editor.can().toggleBold()
            ? [
                {
                  type: 'submenu',
                  label: t('Format'),
                  icon: 'bold',
                  entries: () => textTools(editor).map(toolEntry),
                } as const,
              ]
            : []),
          {
            type: 'item',
            label: t('Duplizieren'),
            icon: 'copy',
            onSelect: () => {
              editor.chain().focus().insertContentAt(end, node).run()
            },
          },
          {
            type: 'item',
            label: t('Löschen'),
            icon: 'trash',
            danger: true,
            onSelect: () => {
              editor.chain().focus().deleteRange({ from: pos, to: end }).run()
            },
          },
        ]
      }

      plus.addEventListener('click', () => {
        const { node, pos } = hovered
        if (!node) return
        openMenuBelow(
          plus,
          addEntries(editor, openDialog, () => lineBelow({ node, pos })),
        )
      })
      grip.addEventListener('click', () => {
        const { node, pos } = hovered
        if (!node) return
        editor.chain().focus().setNodeSelection(pos).run()
        openMenuBelow(grip, blockEntries({ node, pos }))
      })
    },
  }
}
