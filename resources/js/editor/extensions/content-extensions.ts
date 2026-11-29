/**
 * The content extensions of the editor in one place – the editor adds
 * placeholder, slash menu and its own nodes on top.
 */
import type { Extensions } from '@tiptap/core'
import { StarterKit } from '@tiptap/starter-kit'
import { CharacterCount } from '@tiptap/extensions'
import { TaskItem, TaskList } from '@tiptap/extension-list'
import { Highlight } from '@tiptap/extension-highlight'
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table'
import { spoilerExtensions } from './spoiler'

export function contentExtensions(): Extensions {
  return [
    StarterKit.configure({
      heading: { levels: [1, 2, 3] },
      link: { openOnClick: false, autolink: true, HTMLAttributes: { rel: 'noopener noreferrer' } },
      codeBlock: { languageClassPrefix: 'language-' },
    }),
    TaskList,
    TaskItem.configure({ nested: true }),
    Highlight,
    // Tables must not burst the column: they get the full width and are
    // resized by hand instead of jumping while typing.
    Table.configure({ resizable: true, lastColumnResizable: false }),
    TableRow,
    TableHeader,
    TableCell,
    ...spoilerExtensions(),
    CharacterCount,
  ]
}
