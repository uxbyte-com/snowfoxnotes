/**
 * Accent colours. The shades are chosen so that they meet the WCAG contrast
 * requirements in light and dark mode – change them only with a contrast
 * check. The values live in resources/data/accents.json, which the server reads
 * too (the start script in layouts/partials/theme-boot and the instance default).
 */
import ACCENT_DATA from '../../data/accents.json'
import { HtmlData } from './dom-contract'
import { localized } from './i18n'

export interface AccentScheme {
  accent: string
  accentText: string
  accentSelection: string
  accentQuiet: string
}

export interface AccentDefinition {
  id: string
  /** The name in the page language (German in the file, English from `en`). */
  label: string
  en: string
  /** Colour of the swatch in the settings. */
  swatch: string
  light: AccentScheme
  dark: AccentScheme
}

export const ACCENTS: AccentDefinition[] = ACCENT_DATA.map(localized)

export const DEFAULT_ACCENT = 'blue'

/** The colour accounts start with on this instance (Einstellungen → Auftritt) – Snowfox blue unless set. */
export function instanceAccent(): string {
  const accent = document.documentElement.dataset[HtmlData.brandAccent]
  return isAccentId(accent) ? (accent as string) : DEFAULT_ACCENT
}

/** The accent with this id, falling back to the first (default) one. */
export function accentById(id: string): AccentDefinition {
  const fallback = ACCENTS[0]
  if (!fallback) throw new Error('No accents defined.')
  return ACCENTS.find((entry) => entry.id === id) ?? fallback
}

export function isAccentId(value: unknown): boolean {
  return typeof value === 'string' && ACCENTS.some((accent) => accent.id === value)
}
