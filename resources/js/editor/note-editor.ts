/**
 * The note editor – composition root.
 *
 * TipTap edits HTML in the browser; markdown is stored on the server (see
 * autosave.ts). When the note changes from outside (version restored, other
 * device), the server rebuilds the container (`wire:key` with a stamp). The
 * Alpine wrapper lives in components/note-editor.ts; the offline view mounts
 * the editor directly.
 */
import { t } from '../lib/i18n'
import { Editor } from '@tiptap/core'
import { canUseAi } from '../lib/role'
import { prefs } from '../stores/prefs'
import { markdownToHtml, untitledNote, type FileStore } from '../lib/markdown'
import { h } from '../ui/dom'
import { createAttachments } from './attachments'
import { createAutosave, type SaveResult } from './autosave'
import { createBlockHandle } from './block-handle'
import { buildExtensions } from './build-extensions'
import { keepCaretVisible } from './caret-visibility'
import { handleContentClick } from './content-click'
import { openDayDialog } from './dialogs/day-dialog'
import { openDiagramDialog } from './dialogs/diagram-dialog'
import { openLinkDialog, type LinkTarget } from './dialogs/link-dialog'
import { closeQuickDraft, quickActions } from './dialogs/quick-actions'
import type { DayChoice } from './extensions/day-command'
import { accountLabel, type Account } from './extensions/mention-command'
import { createFindBar } from './find-bar'
import { watchRemoteRevision } from './remote-watch'
import { editTaskDay } from './task-days'
import { mentionEntries } from './mention-edit'
import { openMenuBelow } from '../ui/menu'
import { buildBubble, buildToolbars } from './ui/toolbar'
import { SuggestMenu } from './ui/suggest-menu'
import type { BlockDefinition, DialogKind } from '../lib/blocks'

const BANNER_MS = 4000

export interface EditorPayload {
  id: string
  markdown: string
  missing: string[]
  files: FileStore
  revision: number
  editable: boolean
  /** Whether the AI picks keywords out of the note (App\Services\Notes\Keywords). */
  keywords?: boolean
}

/** What the surrounding component provides: saving and loading run through it. */
export interface EditorHost {
  save: (markdown: string, base: number) => Promise<SaveResult>
  linkTargets: (query: string) => Promise<LinkTarget[]>
  mention: (userId: number) => Promise<boolean>
  /** The person is no longer called into the note – their inbox entry goes. */
  withdrawMention: (userId: number) => Promise<void>
  remoteRevision?: () => Promise<number>
  reload?: () => void
  /** Text from the AI-Assistant went into the note – the server marks it as such. */
  markAiText?: () => void
  openNote: (id: string) => void
  onSaved?: () => void
  /** Offline: files cannot be uploaded. */
  offline?: boolean
}

export interface MountEditorOptions {
  payload: EditorPayload
  content: HTMLElement
  bars: HTMLElement
  scroller: HTMLElement
  host: EditorHost
  people: Account[]
  onWords: (count: number) => void
  onBanner: (text: string | null) => void
}

export interface MountedEditor {
  editor: Editor
  flush: () => void
  destroy: () => void
  find: () => void
  linkNote: () => void
  isDirty: () => boolean
  setBanner: (text: string | null) => void
  /** See `Autosave.adoptRevision`. */
  adoptRevision: (from: number, to: number) => void
}

function createSuggestMenus() {
  return {
    slash: new SuggestMenu<BlockDefinition>(
      (item) => ({ key: item.id, icon: item.icon, label: item.label, hint: item.hint }),
      null,
      (query) => t('Keine Blockart zu „:query“', { query }),
    ),
    mention: new SuggestMenu<Account>(
      (person) => ({
        key: String(person.id),
        icon: 'person',
        label: accountLabel(person),
        hint: person.self ? t('Erinnerung in deinem Posteingang') : t('bekommt einen Eintrag im Posteingang'),
      }),
      t('Person benachrichtigen'),
      (query) => t('Niemand mit „:query“', { query }),
    ),
    day: new SuggestMenu<DayChoice>(
      (choice) => ({ key: choice.day ?? 'pick', icon: 'calendar', label: choice.label, hint: choice.hint }),
      t('Termin für die Aufgabe'),
      () => '',
    ),
  }
}

export function mountEditor(options: MountEditorOptions): MountedEditor {
  const { payload, host, onBanner } = options
  const cleanup: Array<() => void> = []
  let bannerTimer: number | undefined
  // The editor is created after its extensions, which already need callbacks into it.
  let instance: Editor | null = null
  const editor = (): Editor => {
    if (!instance) throw new Error('The editor is not mounted yet.')
    return instance
  }

  const menus = createSuggestMenus()
  const findBar = createFindBar(editor)
  const blockHandle = createBlockHandle()
  const bubbleHost = h('div', { class: 'bubble-host' })
  const attachments = createAttachments({ editor, content: options.content, offline: host.offline === true, onBanner })
  const autosave = createAutosave({
    editor,
    initialMarkdown: payload.markdown,
    initialRevision: payload.revision,
    editable: payload.editable,
    save: host.save,
    onBanner,
    onSaved: host.onSaved,
  })

  async function linkNote(): Promise<void> {
    if (!editor().isEditable) return
    const target = await openLinkDialog(host.linkTargets)
    if (!target) return
    editor()
      .chain()
      .focus()
      .insertContent([
        { type: 'noteLink', attrs: { noteId: target.id, label: target.title.trim() || untitledNote() } },
        { type: 'text', text: ' ' },
      ])
      .run()
  }

  /** An existing diagram is replaced in place, a new one inserted at the caret. */
  async function editDiagram(pos: number | null, source: string): Promise<void> {
    const result = await openDiagramDialog(source, !host.offline && canUseAi())
    if (result === null) return
    const chain = editor().chain().focus()
    if (pos !== null) chain.setNodeSelection(pos)
    chain.insertContent({ type: 'noteDiagram', attrs: { source: result.source } }).run()
    if (result.ai) host.markAiText?.()
  }

  /** The inbox entry is created right when the person is picked – not only on save. */
  async function notifyPerson(person: Account): Promise<void> {
    autosave.flush()
    const ok = await host.mention(person.id).catch(() => false)
    onBanner(
      ok && person.self
        ? t('Die Notiz steht jetzt in deinem Posteingang.')
        : ok
          ? t(':name findet die Notiz jetzt im Posteingang.', { name: person.name })
          : t(':name ließ sich nicht benachrichtigen – der Server war nicht erreichbar.', { name: person.name }),
    )
    window.clearTimeout(bannerTimer)
    bannerTimer = window.setTimeout(() => onBanner(null), BANNER_MS)
  }

  /** A click on "@Name": someone else instead, or nobody (mention-edit.ts). */
  function editMention(pos: number, element: Element): void {
    openMenuBelow(
      element,
      mentionEntries(editor(), pos, {
        people: options.people,
        notify: (person) => void notifyPerson(person),
        withdraw: (userId) => void host.withdrawMention(userId).catch(() => undefined),
      }),
    )
  }

  /** "Datum wählen …" in the ">" menu – the day goes where the ">" was. */
  async function pickDay(pos: number): Promise<void> {
    const day = await openDayDialog(null)
    if (day) editor().chain().focus().insertContentAt(pos, `>${day} `).run()
  }

  const openDialogFor = (dialog: DialogKind) => {
    if (dialog === 'noteLink') void linkNote()
    else if (dialog === 'taskDay') void editTaskDay(editor())
    else if (dialog === 'diagram') void editDiagram(null, '')
    else attachments.pick(dialog)
  }

  instance = new Editor({
    element: options.content,
    extensions: buildExtensions({
      editable: payload.editable,
      people: () => options.people,
      bubble: bubbleHost,
      blockHandle,
      onSlashState: (state) => menus.slash.update(state),
      onSlashKey: (event) => menus.slash.keydown(event),
      onMentionState: (state) => menus.mention.update(options.people.length > 0 ? state : null),
      onMentionKey: (event) => menus.mention.keydown(event),
      onMention: (person) => void notifyPerson(person),
      // Typing a date by hand goes on undisturbed – the menu only shows while it has something to offer.
      onDayState: (state) => menus.day.update(state && state.items.length > 0 ? state : null),
      onDayKey: (event) => menus.day.keydown(event),
      onDayPick: (pos) => void pickDay(pos),
      onDialog: openDialogFor,
      onFindState: (summary) => findBar.show(summary),
    }),
    editable: payload.editable,
    content: markdownToHtml(payload.markdown, payload.files, payload.missing),
    editorProps: {
      // Spell check as the person chose it (Einstellungen → Notizen und Start).
      attributes: { spellcheck: String(prefs.spellcheck), 'aria-label': t('Notizinhalt') },
      handleClickOn: (_view, pos, _node, nodePos, event) =>
        handleContentClick(event.target instanceof Element ? event.target : null, nodePos, {
          editable: () => editor().isEditable,
          editDiagram: (pos, source) => void editDiagram(pos, source),
          editDay: () => void editTaskDay(editor(), pos),
          editMention,
          openNote: host.openNote,
          onBanner,
        }),
    },
    onUpdate: () => {
      autosave.schedule()
      options.onWords(editor().storage.characterCount.words())
    },
    onTransaction: () => {
      toolbars.refresh()
      bubble.refresh()
    },
  })

  const toolbars = buildToolbars(instance, openDialogFor)
  const bubble = buildBubble(instance, {
    linkNote: () => void linkNote(),
    ai: (anchor) => quickActions(editor(), anchor, () => host.markAiText?.()),
  })
  bubbleHost.append(bubble.element)
  blockHandle.attach(instance, openDialogFor)

  if (payload.editable) options.bars.append(toolbars.element)
  options.bars.append(findBar.element)
  // The host outlives the editor (Livewire leaves it alone) – take the bars along.
  cleanup.push(() => {
    toolbars.element.remove()
    findBar.element.remove()
  })
  options.onWords(instance.storage.characterCount.words())

  if (payload.editable && host.remoteRevision && host.reload) {
    cleanup.push(
      watchRemoteRevision({
        fetchRevision: host.remoteRevision,
        currentRevision: autosave.revision,
        isDirty: autosave.isDirty,
        reload: host.reload,
      }),
    )
  }
  cleanup.push(keepCaretVisible(instance, options.bars, options.scroller))
  cleanup.push(() => window.clearTimeout(bannerTimer))
  cleanup.push(() => closeQuickDraft(editor()))

  return {
    editor: instance,
    flush: autosave.flush,
    isDirty: autosave.isDirty,
    find: () => findBar.open(),
    linkNote: () => void linkNote(),
    setBanner: onBanner,
    adoptRevision: autosave.adoptRevision,
    destroy() {
      autosave.destroy()
      for (const step of cleanup) step()
      menus.slash.close()
      menus.mention.close()
      menus.day.close()
      attachments.destroy()
      editor().destroy()
    },
  }
}
