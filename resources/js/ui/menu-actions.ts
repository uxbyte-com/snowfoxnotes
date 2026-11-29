/**
 * Actions Blade triggers from buttons (`NotesApp.actions.*`): creating labels
 * and folders, emptying the trash – plus the label prompt the label menu
 * shares.
 */
import { count, t } from '../lib/i18n'
import type { LivewireComponent } from '../types/livewire'
import { confirmDialog, promptDialog } from './dialog'

const LABEL_MAX_LENGTH = 32
const FOLDER_NAME_MAX_LENGTH = 60

/** Labels are stored lower-case, without leading `#`, with dashes for spaces. */
function normalizeLabel(value: string): string {
  return value.trim().replace(/^#+/, '').replace(/\s+/g, '-').toLowerCase().slice(0, LABEL_MAX_LENGTH)
}

/** Asks for a label name – a new one, or the new name of `existing`. */
export function labelPrompt(existing?: string): Promise<string | null> {
  return promptDialog({
    title: existing ? t('Label umbenennen') : t('Neues Label'),
    text: existing
      ? t('Der neue Name wird in allen Notizen übernommen, die dieses Label tragen.')
      : t('Labels erscheinen in der Seitenleiste und lassen sich Notizen im Editor zuweisen.'),
    value: existing ?? '',
    placeholder: t('z. B. arbeit'),
    maxLength: LABEL_MAX_LENGTH,
    confirmLabel: existing ? t('Umbenennen') : t('Anlegen'),
    hint: (value) => {
      const normalized = normalizeLabel(value)
      return normalized && normalized !== value
        ? t('Wird gespeichert als #:label', { label: normalized })
        : t('Kleinbuchstaben, Leerzeichen werden zu Bindestrichen.')
    },
    validate: (value) => normalizeLabel(value) !== '' && normalizeLabel(value) !== existing,
  })
}

/**
 * "Als Vorlage sichern" for a note or a folder. A template of that name is
 * replaced – after asking: `save` answers 'exists' until `replace` is true.
 */
export async function saveAsTemplate(
  save: (name: string, replace: boolean) => Promise<unknown>,
  options: { value: string; text: string },
): Promise<void> {
  const name = await promptDialog({
    title: t('Als Vorlage sichern'),
    text: options.text,
    value: options.value,
    confirmLabel: t('Sichern'),
  })
  if (!name || (await save(name, false)) !== 'exists') return
  const replace = await confirmDialog({
    title: t('Vorlage „:name“ ersetzen?', { name }),
    text: t(
      'Es gibt schon eine Vorlage mit diesem Namen. Sie bekommt den neuen Inhalt; Notizen, die aus ihr entstanden sind, bleiben.',
    ),
    confirmLabel: t('Ersetzen'),
    danger: false,
  })
  if (replace) await save(name, true)
}

export const actions = {
  async newLabel(wire: LivewireComponent): Promise<void> {
    const name = await labelPrompt()
    if (name) await wire.call('createLabel', name)
  },

  async newFolder(wire: LivewireComponent): Promise<void> {
    const name = await promptDialog({
      title: t('Neuer Ordner'),
      placeholder: t('z. B. Projekte'),
      maxLength: FOLDER_NAME_MAX_LENGTH,
    })
    if (name) await wire.call('createFolder', name)
  },

  async emptyTrash(wire: LivewireComponent, total: number): Promise<void> {
    const confirmed = await confirmDialog({
      title: t('Papierkorb leeren?'),
      text: count(
        total,
        ':count Notiz wird endgültig gelöscht. Das lässt sich nicht rückgängig machen.',
        ':count Notizen werden endgültig gelöscht. Das lässt sich nicht rückgängig machen.',
      ),
      confirmLabel: t('Endgültig löschen'),
    })
    if (confirmed) await wire.call('emptyTrash')
  },

  async destroyFolder(wire: LivewireComponent, id: string, name: string): Promise<void> {
    const confirmed = await confirmDialog({
      title: t('„:name“ endgültig löschen?', { name }),
      text: t(
        'Der Ordner verschwindet samt Unterordnern und den Notizen darin. Das lässt sich nicht rückgängig machen.',
      ),
      confirmLabel: t('Endgültig löschen'),
    })
    if (confirmed) await wire.call('destroyFolder', id)
  },
}
