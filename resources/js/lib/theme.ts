/**
 * Appearance. The choice lives in the device preferences (stores/prefs.ts) and
 * is additionally mirrored into localStorage keys of its own: only that way
 * can the start script in layouts/partials/theme-boot.blade.php set the colour scheme before
 * the first paint and avoid a short white flash.
 */
import { accentById } from './accents'
import { t } from './i18n'

export type ThemeChoice = 'system' | 'light' | 'dark'
export type ResolvedTheme = 'light' | 'dark'

export const THEME_STORAGE_KEY = 'notizen-theme'
const ACCENT_STORAGE_KEY = 'notizen-accent'
export const DARK_QUERY = '(prefers-color-scheme: dark)'

/** Labels are getters – the language is read from the page when they are shown. */
export const THEME_OPTIONS: { id: ThemeChoice; label: string }[] = [
  {
    id: 'system',
    get label() {
      return t('Automatisch')
    },
  },
  {
    id: 'light',
    get label() {
      return t('Hell')
    },
  },
  {
    id: 'dark',
    get label() {
      return t('Dunkel')
    },
  },
]

/**
 * Background of the status bar. It must match the surface at the very top on
 * phones – the level itself (`--bg-editor`), not the frame behind it –
 * otherwise a grey stripe sits above the white app.
 */
const THEME_COLOR: Record<ResolvedTheme, string> = {
  light: '#ffffff',
  dark: '#161b22',
}

export function isThemeChoice(value: unknown): value is ThemeChoice {
  return value === 'system' || value === 'light' || value === 'dark'
}

function resolveTheme(choice: ThemeChoice): ResolvedTheme {
  if (choice !== 'system') return choice
  return window.matchMedia(DARK_QUERY).matches ? 'dark' : 'light'
}

/**
 * Sets colour scheme and accent colour.
 *
 * Both are additionally mirrored into localStorage – the start script reads
 * them there before the first paint.
 */
export function applyAppearance(choice: ThemeChoice, accentId: string): ResolvedTheme {
  const resolved = resolveTheme(choice)
  const root = document.documentElement
  root.dataset.theme = resolved
  root.style.colorScheme = resolved
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', THEME_COLOR[resolved])

  const accent = accentById(accentId)
  const scheme = accent[resolved]
  root.style.setProperty('--accent', scheme.accent)
  root.style.setProperty('--accent-text', scheme.accentText)
  root.style.setProperty('--accent-selection', scheme.accentSelection)
  root.style.setProperty('--accent-quiet', scheme.accentQuiet)

  try {
    window.localStorage.setItem(THEME_STORAGE_KEY, choice)
    // Hand over both schemes so the boot script needs no color table – and the id, so it can tell
    // whether the account has picked another colour meanwhile.
    window.localStorage.setItem(
      ACCENT_STORAGE_KEY,
      JSON.stringify({ id: accent.id, light: accent.light, dark: accent.dark }),
    )
  } catch {
    // Private mode: then the start flickers once.
  }
  return resolved
}
