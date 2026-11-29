/**
 * Texts in the language of the page – the counterpart of Laravel's __() on
 * the server (App\Support\Locale picks the language and writes it into
 * `<html lang>`).
 *
 * German is the source: a text is written in German and is its own key in
 * resources/js/lang/en.json. Placeholders work as on the server – `:title`
 * in the text, `{ title }` as the second argument. A text missing from the
 * dictionary stays German – resources/js/lib/i18n.test.ts makes sure none is.
 */
import EN from '../lang/en.json'

export type Language = 'de' | 'en'

const DICTIONARIES: Partial<Record<Language, Record<string, string>>> = { en: EN }

/** The language of the page – German unless the server says otherwise. */
export function language(): Language {
  const lang = typeof document === 'undefined' ? '' : document.documentElement.lang
  return lang.startsWith('en') ? 'en' : 'de'
}

/** For Intl and toLocaleString: "de-DE" or "en-US". */
export function languageTag(): string {
  return language() === 'en' ? 'en-US' : 'de-DE'
}

/**
 * A word German uses for two things English tells apart carries its context in
 * the key – "Sichern [Export]" – which German shows without (lang/de.json does
 * the same on the server).
 */
const CONTEXT = / \[[^\]]+\]$/

export function t(text: string, replace: Record<string, string | number> = {}): string {
  const translated = DICTIONARIES[language()]?.[text] ?? text.replace(CONTEXT, '')
  // Longest names first, so `:count` does not eat the start of `:countAll`.
  return Object.keys(replace)
    .sort((a, b) => b.length - a.length)
    .reduce((result, name) => result.replaceAll(`:${name}`, String(replace[name])), translated)
}

/**
 * An entry of resources/data/*.json whose `label` follows the page language:
 * the German `label` stays the source, `en` carries the English one.
 */
export function localized<T extends { label: string; en: string }>(entry: T): T {
  return {
    ...entry,
    get label() {
      return language() === 'en' ? entry.en : entry.label
    },
  }
}

/**
 * "3 Notizen" – the count in the language's digits, the noun in the right form.
 *
 * Both forms are translated as ONE pair: the key is `singular|plural`
 * ("Notiz|Notizen" → "note|notes"), so a counted noun never collides with the
 * same word standing alone as a heading ("Notizen" → "Notes"). A form that
 * contains `:count` is a whole sentence and gets the number in place
 * (":count Notiz liegt jetzt offline bereit"); otherwise the number goes first.
 */
export function count(n: number, singular: string, plural: string): string {
  const pair = `${singular}|${plural}`
  const [one = singular, many = plural] = (DICTIONARIES[language()]?.[pair] ?? pair).split('|')
  const form = n === 1 ? one : many
  const number = n.toLocaleString(languageTag())
  return form.includes(':count') ? form.replaceAll(':count', number) : `${number} ${form}`
}
