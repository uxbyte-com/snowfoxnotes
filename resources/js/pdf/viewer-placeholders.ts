/**
 * What the viewer shows instead of pages: while loading, while the writing
 * view has the document, and when opening failed.
 */
import { t } from '../lib/i18n'
import { h, iconElement } from '../ui/dom'

/** A spinner, with the download progress once pdf.js reports some. */
export function loadingPlaceholder(progress: string | null): HTMLElement {
  return h(
    'div',
    { class: 'pdf__loading' },
    h('span', { class: 'spinner' }),
    progress === null ? null : h('span', { class: 'pdf__progress' }, progress),
  )
}

/** While writing, the view below rests. */
export function writingPlaceholder(): HTMLElement {
  return h('div', { class: 'pdf__loading' }, h('span', { class: 'pdf__progress' }, t('In Bearbeitung …')))
}

export function errorPlaceholder(text: string, fileName: string): HTMLElement {
  return h(
    'div',
    { class: 'empty-state' },
    iconElement('info', 'empty-state__icon'),
    h('p', { class: 'empty-state__title' }, text),
    h('p', { class: 'empty-state__text' }, fileName),
  )
}

export function openErrorText(error: unknown, offline: boolean): string {
  const kind = (error as { name?: string } | null)?.name
  const httpStatus = (error as { status?: number } | null)?.status
  if (kind === 'PasswordException') return t('Das PDF ist mit einem Passwort geschützt.')
  if (kind === 'InvalidPDFException') return t('Die Datei ist kein lesbares PDF.')
  if (httpStatus === 404 || (error as { missing?: boolean } | null)?.missing)
    return t('Diese Datei liegt nicht auf dem Server.')
  if (offline || !navigator.onLine) return t('Diese Datei ist offline nicht verfügbar.')
  return t('Das PDF ließ sich nicht öffnen.')
}
