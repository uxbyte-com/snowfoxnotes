import { t } from './i18n'

/** iOS-style system colours for top-level folders. Labels are getters – read in the page language when shown. */
export const FOLDER_COLORS = [
  {
    id: 'blue',
    get label() {
      return t('Blau')
    },
    value: '#007AFF',
  },
  {
    id: 'indigo',
    get label() {
      return t('Indigo')
    },
    value: '#5E5CE6',
  },
  {
    id: 'purple',
    get label() {
      return t('Violett')
    },
    value: '#AF52DE',
  },
  {
    id: 'pink',
    get label() {
      return t('Pink')
    },
    value: '#FF2D55',
  },
  {
    id: 'red',
    get label() {
      return t('Rot')
    },
    value: '#FF3B30',
  },
  {
    id: 'orange',
    get label() {
      return t('Orange')
    },
    value: '#FF9500',
  },
  {
    id: 'yellow',
    get label() {
      return t('Gelb')
    },
    value: '#FFB100',
  },
  {
    id: 'green',
    get label() {
      return t('Grün')
    },
    value: '#34C759',
  },
  {
    id: 'teal',
    get label() {
      return t('Türkis')
    },
    value: '#30B0C7',
  },
  {
    id: 'gray',
    get label() {
      return t('Grau')
    },
    value: '#8E8E93',
  },
] as const

export function colorValue(id: string): string {
  return FOLDER_COLORS.find((color) => color.id === id)?.value ?? FOLDER_COLORS[0].value
}

/**
 * Icons a folder row can show instead of the folder. Deliberately few: the row
 * should stay recognisable at a glance, not become a picture puzzle.
 */
export const FOLDER_ICONS = [
  {
    id: 'folder',
    get label() {
      return t('Ordner')
    },
  },
  {
    id: 'note',
    get label() {
      return t('Notiz')
    },
  },
  {
    id: 'notes',
    get label() {
      return t('Liste')
    },
  },
  {
    id: 'pin',
    get label() {
      return t('Nadel')
    },
  },
  {
    id: 'tag',
    get label() {
      return t('Schild')
    },
  },
  {
    id: 'sparkles',
    get label() {
      return t('Funken')
    },
  },
  {
    id: 'person',
    get label() {
      return t('Person')
    },
  },
  {
    id: 'clock',
    get label() {
      return t('Uhr')
    },
  },
  {
    id: 'template',
    get label() {
      return t('Vorlage')
    },
  },
  {
    id: 'image',
    get label() {
      return t('Bild')
    },
  },
  {
    id: 'code',
    get label() {
      return t('Code')
    },
  },
  {
    id: 'database',
    get label() {
      return t('Daten')
    },
  },
] as const

export type FolderIconId = (typeof FOLDER_ICONS)[number]['id']
