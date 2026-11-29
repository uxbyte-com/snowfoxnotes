/**
 * The app's context menus. They are built in the browser and executed on the
 * server: every entry calls a method of the Livewire component the row belongs
 * to (`wire`). Blade reaches them as `NotesApp.menus.*` (see bridge.ts).
 *
 * Entries that change nothing (offline, export, versions, find, select) carry
 * `readOnly: true`; readers only ever see those.
 */
import { editorMenu, noteMenu } from './note-menus'
import { folderMenu, labelMenu } from './sidebar-menus'
import { createMenu, plusMenu, sortMenu, templatesMenu } from './workspace-menus'

export { actions } from './menu-actions'
export type { NoteInfo } from './note-menus'
export type { FolderInfo } from './sidebar-menus'

export const menus = {
  folder: folderMenu,
  label: labelMenu,
  note: noteMenu,
  editor: editorMenu,
  sort: sortMenu,
  templates: templatesMenu,
  plus: plusMenu,
  create: createMenu,
}
