/**
 * The toolbars above the text: formatting, a table row when needed, and the
 * floating bar over a selection. Built once; on every change only the states
 * are updated. What is used all the time has a button of its own, the rest
 * waits in the two menus – a row of everything is hard to read.
 */
import { t } from '../../lib/i18n'
import type { ChainedCommands, Editor } from '@tiptap/core'
import { canUseAi } from '../../lib/role'
import { CssClass } from '../../lib/dom-contract'
import type { DialogKind } from '../../lib/blocks'
import { h, iconElement, type IconName } from '../../ui/dom'
import { promptDialog } from '../../ui/dialog'
import { openMenuBelow, type MenuEntry } from '../../ui/menu'
import { convertEntries, currentBlock, insertEntries } from './block-entries'

export interface Tool {
  icon: IconName
  label: string
  run: () => void
  active?: () => boolean
  enabled?: () => boolean
}

/** A button that opens a menu. `shown` is what it says right now, when that changes. */
interface MenuTool {
  icon: IconName
  label: string
  shown?: () => { icon: IconName; label: string }
  entries: () => MenuEntry[]
  wide?: boolean
}

type Entry = Tool | MenuTool | 'divider' | 'spacer'

export interface Toolbar {
  element: HTMLDivElement
  refresh(): void
}

function toolButton(tool: Tool): HTMLButtonElement {
  return h(
    'button',
    {
      type: 'button',
      class: 'tool',
      title: tool.label,
      'aria-label': tool.label,
      // Keep focus in the editor so the selection survives.
      onmousedown: (event: Event) => event.preventDefault(),
      onclick: tool.run,
    },
    iconElement(tool.icon),
  )
}

/** Returns how to bring the button up to date. */
function menuButton(tool: MenuTool): { button: HTMLButtonElement; refresh: () => void } {
  const icon = h('span', { class: 'tool__icon' }, iconElement(tool.icon))
  const text = h('span', { class: 'tool__text' }, tool.label)
  const button: HTMLButtonElement = h(
    'button',
    {
      type: 'button',
      class: `tool tool--menu${tool.wide ? ' tool--wide' : ''}`,
      title: tool.label,
      'aria-label': tool.label,
      'aria-haspopup': 'menu',
      onmousedown: (event: Event) => event.preventDefault(),
      onclick: () => openMenuBelow(button, tool.entries()),
    },
    icon,
    text,
    iconElement('chevronDown', 'tool__chevron'),
  )
  let shown = ''
  const refresh = () => {
    const now = tool.shown?.()
    if (!now || now.label === shown) return
    shown = now.label
    icon.replaceChildren(iconElement(now.icon))
    text.textContent = now.label
  }
  return { button, refresh }
}

function bar(entries: Entry[], className: string, label: string, prefix?: Node): Toolbar {
  const element = h('div', { class: className, role: 'toolbar', 'aria-label': label })
  if (prefix) element.append(prefix)
  const buttons: [Tool, HTMLButtonElement][] = []
  const menus: (() => void)[] = []
  for (const entry of entries) {
    if (entry === 'divider' || entry === 'spacer') {
      element.append(h('span', { class: `tool__${entry}` }))
      continue
    }
    if ('entries' in entry) {
      const { button, refresh } = menuButton(entry)
      menus.push(refresh)
      element.append(button)
      continue
    }
    const button = toolButton(entry)
    buttons.push([entry, button])
    element.append(button)
  }
  const refresh = () => {
    for (const [tool, button] of buttons) {
      const on = tool.active?.() ?? false
      button.classList.toggle('tool--on', on)
      if (tool.active) button.setAttribute('aria-pressed', String(on))
      button.disabled = tool.enabled ? !tool.enabled() : false
    }
    for (const update of menus) update()
  }
  return { element, refresh }
}

async function toggleLink(editor: Editor): Promise<void> {
  if (editor.isActive('link')) {
    editor.chain().focus().unsetLink().run()
    return
  }
  const previous = (editor.getAttributes('link').href as string | undefined) ?? 'https://'
  const href = await promptDialog({
    title: t('Link'),
    label: t('Adresse'),
    value: previous,
    confirmLabel: t('Verlinken'),
  })
  if (href === null) return
  if (!href.trim()) editor.chain().focus().unsetLink().run()
  else editor.chain().focus().setLink({ href: href.trim() }).run()
}

/**
 * A toggle for a mark or a node (bold, list, table, …): runs `command` and
 * lights up while `name` is active at the selection.
 */
function toggleTool(
  editor: Editor,
  icon: IconName,
  label: string,
  name: string,
  command: (chain: ChainedCommands) => ChainedCommands,
): Tool {
  return { icon, label, run: () => command(editor.chain().focus()).run(), active: () => editor.isActive(name) }
}

/** Everything that formats text – one list, so both bars and the menu of a block read the same. */
export function textTools(editor: Editor): Tool[] {
  return [
    toggleTool(editor, 'bold', t('Fett'), 'bold', (chain) => chain.toggleBold()),
    toggleTool(editor, 'italic', t('Kursiv'), 'italic', (chain) => chain.toggleItalic()),
    toggleTool(editor, 'underline', t('Unterstrichen'), 'underline', (chain) => chain.toggleUnderline()),
    toggleTool(editor, 'strike', t('Durchgestrichen'), 'strike', (chain) => chain.toggleStrike()),
    toggleTool(editor, 'highlight', t('Hervorheben'), 'highlight', (chain) => chain.toggleHighlight()),
    toggleTool(editor, 'code', t('Code'), 'code', (chain) => chain.toggleCode()),
    { icon: 'link', label: t('Link'), run: () => void toggleLink(editor), active: () => editor.isActive('link') },
  ]
}

function historyTools(editor: Editor): Tool[] {
  const chain = () => editor.chain().focus()
  return [
    { icon: 'undo', label: t('Widerrufen'), run: () => chain().undo().run(), enabled: () => editor.can().undo() },
    { icon: 'redo', label: t('Wiederholen'), run: () => chain().redo().run(), enabled: () => editor.can().redo() },
  ]
}

export function buildToolbars(editor: Editor, openDialog: (dialog: DialogKind) => void): Toolbar {
  const chain = () => editor.chain().focus()
  const main = bar(
    [
      {
        icon: 'text',
        label: t('Blockart'),
        shown: () => {
          const block = currentBlock(editor)
          return { icon: block?.icon ?? 'text', label: block?.label ?? t('Text') }
        },
        entries: () => convertEntries(editor),
        wide: true,
      },
      'divider',
      ...textTools(editor),
      'divider',
      toggleTool(editor, 'bulletList', t('Aufzählung'), 'bulletList', (c) => c.toggleBulletList()),
      toggleTool(editor, 'orderedList', t('Nummerierte Liste'), 'orderedList', (c) => c.toggleOrderedList()),
      toggleTool(editor, 'taskList', t('Aufgabenliste'), 'taskList', (c) => c.toggleTaskList()),
      'divider',
      { icon: 'plus', label: t('Einfügen'), entries: () => insertEntries(editor, openDialog) },
      'spacer',
      ...historyTools(editor),
    ],
    CssClass.editorToolbar,
    t('Formatierung'),
  )

  // A second row for tables – only while the caret is inside one. Phones have
  // no context menu, and a table cannot be dragged blindly.
  const table = bar(
    [
      { icon: 'rowBefore', label: t('Zeile darüber'), run: () => chain().addRowBefore().run() },
      { icon: 'rowAfter', label: t('Zeile darunter'), run: () => chain().addRowAfter().run() },
      {
        icon: 'rowDelete',
        label: t('Zeile löschen'),
        run: () => chain().deleteRow().run(),
        enabled: () => editor.can().deleteRow(),
      },
      'divider',
      { icon: 'colBefore', label: t('Spalte links'), run: () => chain().addColumnBefore().run() },
      { icon: 'colAfter', label: t('Spalte rechts'), run: () => chain().addColumnAfter().run() },
      {
        icon: 'colDelete',
        label: t('Spalte löschen'),
        run: () => chain().deleteColumn().run(),
        enabled: () => editor.can().deleteColumn(),
      },
      'divider',
      { icon: 'header', label: t('Kopfzeile umschalten'), run: () => chain().toggleHeaderRow().run() },
      { icon: 'trash', label: t('Tabelle löschen'), run: () => chain().deleteTable().run() },
    ],
    `${CssClass.editorToolbar} ${CssClass.editorToolbar}--table`,
    t('Tabelle'),
    h('span', { class: 'tool__label' }, t('Tabelle')),
  )

  const element = h('div', { class: 'editor__bars' }, main.element, table.element)
  const refresh = () => {
    main.refresh()
    const inTable = editor.isActive('table')
    table.element.hidden = !inTable
    if (inTable) table.refresh()
  }
  refresh()
  return { element, refresh }
}

export interface BubbleActions {
  linkNote: () => void
  ai: (anchor: HTMLElement) => void
}

export function buildBubble(editor: Editor, actions: BubbleActions): Toolbar {
  const result = bar(
    [...textTools(editor), 'divider', { icon: 'noteLink', label: t('Notiz verlinken'), run: actions.linkNote }],
    'bubble-menu',
    t('Auswahl formatieren'),
  )
  // Only for accounts allowed to use the AI.
  if (canUseAi()) {
    const ai = toolButton({ icon: 'sparkles', label: t('Mit KI bearbeiten'), run: () => actions.ai(ai) })
    ai.classList.add('tool--ai')
    result.element.append(h('span', { class: 'tool__divider' }), ai)
  }
  return result
}
