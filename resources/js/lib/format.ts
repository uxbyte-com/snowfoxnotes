/** Number and text formatting for the UI. Counts with their noun: count() in i18n.ts. */
import { language } from './i18n'

const KB = 1024
const MB = KB * 1024
const GB = MB * 1024

/** File sizes the way people read them: "512 kB", "3,4 MB", "1,25 GB" – a decimal point in English. */
export function formatBytes(value: number): string {
  const decimal = (n: number, digits: number) => {
    const text = n.toFixed(digits)
    return language() === 'en' ? text : text.replace('.', ',')
  }
  if (value < MB) return `${Math.max(0, Math.round(value / KB))} kB`
  if (value < GB) return `${decimal(value / MB, 1)} MB`
  return `${decimal(value / GB, 2)} GB`
}

/** Joins the filled parts of a status line – empty slots (null, false, '') drop out. */
export function joinParts(parts: (string | null | false | undefined)[], separator = ' · '): string {
  return parts.filter(Boolean).join(separator)
}
