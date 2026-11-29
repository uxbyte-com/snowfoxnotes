/**
 * Reading and accessibility: typeface, text size, line spacing, line width,
 * contrast, motion and links. Everything lands as a data attribute on the
 * root element; the stylesheet turns those into variables (app.css,
 * "Reading"). The start script in layouts/partials/theme-boot.blade.php sets
 * the same attributes from READING_STORAGE_KEY before the first paint.
 */
import { t } from './i18n'

export type Typeface = 'system' | 'atkinson' | 'lexend' | 'opendyslexic' | 'literata'
export type FontSize = 'small' | 'medium' | 'large' | 'xlarge'
export type LineWidth = 'narrow' | 'medium' | 'wide'
export type Leading = 'normal' | 'relaxed' | 'loose'
/** `system` follows `prefers-contrast` / `prefers-reduced-motion`; the other value forces it. */
export type ContrastChoice = 'system' | 'more'
export type MotionChoice = 'system' | 'reduce'

export interface Reading {
  typeface: Typeface
  fontSize: FontSize
  lineWidth: LineWidth
  leading: Leading
  contrast: ContrastChoice
  motion: MotionChoice
  underlineLinks: boolean
}

/** localStorage key – read by the start script; the name stays German for existing devices. */
export const READING_STORAGE_KEY = 'notizen-lesen'

interface Option<T extends string> {
  id: T
  label: string
}

// Labels and hints are getters: the language is read from the page when they are shown.
export const TYPEFACES: (Option<Typeface> & { hint: string })[] = [
  {
    id: 'system',
    get label() {
      return t('System')
    },
    get hint() {
      return t('Die Schrift deines Geräts')
    },
  },
  {
    id: 'atkinson',
    label: 'Atkinson Hyperlegible',
    get hint() {
      return t('Für schwache Augen entworfen – klar unterscheidbare Buchstaben')
    },
  },
  {
    id: 'lexend',
    label: 'Lexend',
    get hint() {
      return t('Weit gesetzt, für ruhiges, flüssiges Lesen')
    },
  },
  {
    id: 'opendyslexic',
    label: 'OpenDyslexic',
    get hint() {
      return t('Schwere Grundlinie, hilft bei Legasthenie')
    },
  },
  {
    id: 'literata',
    label: 'Literata',
    get hint() {
      return t('Serifenschrift für lange Texte')
    },
  },
]

export const FONT_SIZES: Option<FontSize>[] = [
  {
    id: 'small',
    get label() {
      return t('Klein')
    },
  },
  {
    id: 'medium',
    get label() {
      return t('Normal')
    },
  },
  {
    id: 'large',
    get label() {
      return t('Groß')
    },
  },
  {
    id: 'xlarge',
    get label() {
      return t('Sehr groß')
    },
  },
]

export const LINE_WIDTHS: Option<LineWidth>[] = [
  {
    id: 'narrow',
    get label() {
      return t('Schmal')
    },
  },
  {
    id: 'medium',
    get label() {
      return t('Normal')
    },
  },
  {
    id: 'wide',
    get label() {
      return t('Breit')
    },
  },
]

export const LEADINGS: Option<Leading>[] = [
  {
    id: 'normal',
    get label() {
      return t('Normal')
    },
  },
  {
    id: 'relaxed',
    get label() {
      return t('Weit')
    },
  },
  {
    id: 'loose',
    get label() {
      return t('Sehr weit')
    },
  },
]

export const CONTRASTS: Option<ContrastChoice>[] = [
  {
    id: 'system',
    get label() {
      return t('Automatisch')
    },
  },
  {
    id: 'more',
    get label() {
      return t('Erhöht')
    },
  },
]

export const MOTIONS: Option<MotionChoice>[] = [
  {
    id: 'system',
    get label() {
      return t('Automatisch')
    },
  },
  {
    id: 'reduce',
    get label() {
      return t('Reduziert')
    },
  },
]

/** Width of the text column per step, in pixels – mirrors `--reading-width` in app.css. */
export const LINE_WIDTH_PX: Record<LineWidth, number> = { narrow: 600, medium: 720, wide: 940 }

export const READING_DEFAULTS: Reading = {
  typeface: 'system',
  fontSize: 'medium',
  lineWidth: 'medium',
  leading: 'normal',
  contrast: 'system',
  motion: 'system',
  underlineLinks: false,
}

const oneOf = <T extends string>(options: Option<T>[], value: unknown, fallback: T): T =>
  options.some((option) => option.id === value) ? (value as T) : fallback

/** Repairs unknown values (older versions, manual edits). */
export function sanitizeReading(stored: Partial<Record<keyof Reading, unknown>>): Reading {
  return {
    typeface: oneOf(TYPEFACES, stored.typeface, READING_DEFAULTS.typeface),
    fontSize: oneOf(FONT_SIZES, stored.fontSize, READING_DEFAULTS.fontSize),
    lineWidth: oneOf(LINE_WIDTHS, stored.lineWidth, READING_DEFAULTS.lineWidth),
    leading: oneOf(LEADINGS, stored.leading, READING_DEFAULTS.leading),
    contrast: oneOf(CONTRASTS, stored.contrast, READING_DEFAULTS.contrast),
    motion: oneOf(MOTIONS, stored.motion, READING_DEFAULTS.motion),
    underlineLinks: stored.underlineLinks === true,
  }
}

/** Writes the choice onto the root element and hands it to the start script. */
export function applyReading(reading: Reading): void {
  const root = document.documentElement
  root.dataset.typeface = reading.typeface
  root.dataset.font = reading.fontSize
  root.dataset.width = reading.lineWidth
  root.dataset.leading = reading.leading
  root.dataset.contrast = reading.contrast
  root.dataset.motion = reading.motion
  root.dataset.links = reading.underlineLinks ? 'underline' : 'plain'
  try {
    window.localStorage.setItem(READING_STORAGE_KEY, JSON.stringify(reading))
  } catch {
    // Private mode: then the start shows the defaults for a moment.
  }
}
