/**
 * Assembles the TipTap extensions of a note editor: content, placeholder,
 * our own nodes, the "/", "@" and ">" suggestions, find-in-note, the days of tasks
 * and – when the note is editable – the floating bubble and the block drag handle.
 */
import type { Editor, Extensions } from '@tiptap/core'
import { Placeholder } from '@tiptap/extensions'
import { BubbleMenu } from '@tiptap/extension-bubble-menu'
import { DragHandle } from '@tiptap/extension-drag-handle'
import { NodeSelection } from '@tiptap/pm/state'
import type { DialogKind } from '../lib/blocks'
import { t } from '../lib/i18n'
import type { BlockHandle } from './block-handle'
import { contentExtensions } from './extensions/content-extensions'
import { DateTokens } from './extensions/date-tokens'
import { DayCommand, type DayState } from './extensions/day-command'
import { FindInNote, type FindSummary } from './extensions/find-in-note'
import { MentionCommand, type Account, type MentionState } from './extensions/mention-command'
import { SlashCommand, type SlashState } from './extensions/slash-command'
import { NoteDiagram } from './nodes/note-diagram'
import { NoteFile } from './nodes/note-file'
import { NoteImage } from './nodes/note-image'
import { NoteLink } from './nodes/note-link'
import { NoteMention } from './nodes/note-mention'

export interface ExtensionCallbacks {
  editable: boolean
  people: () => Account[]
  bubble: HTMLElement
  blockHandle: BlockHandle
  onSlashState: (state: SlashState | null) => void
  onSlashKey: (event: KeyboardEvent) => boolean
  onMentionState: (state: MentionState | null) => void
  onMentionKey: (event: KeyboardEvent) => boolean
  onMention: (person: Account) => void
  onDayState: (state: DayState | null) => void
  onDayKey: (event: KeyboardEvent) => boolean
  onDayPick: (pos: number) => void
  onDialog: (dialog: DialogKind) => void
  onFindState: (summary: FindSummary) => void
}

export function buildExtensions(callbacks: ExtensionCallbacks): Extensions {
  const extensions: Extensions = [
    ...contentExtensions(),
    Placeholder.configure({ placeholder: t('Schreib los …  /  für Blockarten') }),
    SlashCommand.configure({
      onStateChange: callbacks.onSlashState,
      keyHandler: callbacks.onSlashKey,
      onRequestDialog: callbacks.onDialog,
    }),
    NoteLink,
    NoteImage,
    NoteDiagram,
    NoteFile,
    NoteMention,
    MentionCommand.configure({
      onStateChange: callbacks.onMentionState,
      people: callbacks.people,
      keyHandler: callbacks.onMentionKey,
      onMention: callbacks.onMention,
    }),
    FindInNote.configure({ onStateChange: callbacks.onFindState }),
    DateTokens,
    DayCommand.configure({
      onStateChange: callbacks.onDayState,
      keyHandler: callbacks.onDayKey,
      onPick: callbacks.onDayPick,
    }),
  ]
  if (!callbacks.editable) return extensions

  return [
    ...extensions,
    BubbleMenu.configure({
      element: callbacks.bubble,
      // A whole block chosen with the grip has its own menu; an image takes no formats anyway.
      shouldShow: ({ editor, from, to }: { editor: Editor; from: number; to: number }) =>
        from !== to &&
        !(editor.state.selection instanceof NodeSelection) &&
        !editor.isActive('codeBlock') &&
        editor.isEditable,
    }),
    DragHandle.configure({
      render: () => callbacks.blockHandle.element,
      // The runtime also passes the node position; the published typings lack it.
      onNodeChange: (data) => callbacks.blockHandle.onNodeChange(data),
    }),
  ]
}
