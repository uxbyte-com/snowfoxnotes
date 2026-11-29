/**
 * A click on a mention (`@Name`, nodes/note-mention.ts): call someone else
 * instead, or nobody. The new person gets their inbox entry right away, like
 * after "@"; the one no longer named anywhere in the note loses theirs.
 */
import type { Editor } from '@tiptap/core'
import type { Node as ProseMirrorNode } from '@tiptap/pm/model'
import { t } from '../lib/i18n'
import type { MenuEntry } from '../ui/menu'
import { accountLabel, type Account } from './extensions/mention-command'

export interface MentionEditing {
  people: Account[]
  /** Calls the person into the note (the inbox entry, the banner). */
  notify: (person: Account) => void
  withdraw: (userId: number) => void
}

export function stillMentioned(doc: ProseMirrorNode, personId: string): boolean {
  let found = false
  doc.descendants((node) => {
    if (found) return false
    if (node.type.name === 'noteMention' && String(node.attrs.personId) === personId) found = true
    return !found
  })
  return found
}

function mentionAt(editor: Editor, pos: number): ProseMirrorNode | null {
  const node = editor.state.doc.nodeAt(pos)
  return node?.type.name === 'noteMention' ? node : null
}

export function replaceMention(editor: Editor, pos: number, person: Account, editing: MentionEditing): void {
  const node = mentionAt(editor, pos)
  if (!node) return
  const previous = String(node.attrs.personId)
  editor
    .chain()
    .focus()
    .command(({ tr }) => {
      tr.setNodeMarkup(pos, undefined, { personId: String(person.id), name: person.name })
      return true
    })
    .run()
  editing.notify(person)
  if (!stillMentioned(editor.state.doc, previous)) editing.withdraw(Number(previous))
}

export function removeMention(editor: Editor, pos: number, editing: MentionEditing): void {
  const node = mentionAt(editor, pos)
  if (!node) return
  const previous = String(node.attrs.personId)
  editor
    .chain()
    .focus()
    .deleteRange({ from: pos, to: pos + node.nodeSize })
    .run()
  if (!stillMentioned(editor.state.doc, previous)) editing.withdraw(Number(previous))
}

/** The menu of the mention at `pos` – the other people, then "remove". */
export function mentionEntries(editor: Editor, pos: number, editing: MentionEditing): MenuEntry[] {
  const node = mentionAt(editor, pos)
  if (!node) return []
  const current = String(node.attrs.personId)
  return [
    { type: 'title', label: t('Stattdessen benachrichtigen') },
    ...editing.people.map((person): MenuEntry => ({
      type: 'item',
      label: accountLabel(person),
      icon: 'person',
      checked: String(person.id) === current,
      disabled: String(person.id) === current,
      onSelect: () => replaceMention(editor, pos, person, editing),
    })),
    { type: 'separator' },
    {
      type: 'item',
      label: t('Erwähnung entfernen'),
      icon: 'close',
      danger: true,
      onSelect: () => removeMention(editor, pos, editing),
    },
  ]
}
