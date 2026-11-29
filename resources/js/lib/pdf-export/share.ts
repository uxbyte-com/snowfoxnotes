/**
 * Offers a file to take along.
 *
 * On tablets via the share sheet – it offers "Save to Files" and works when
 * the app runs from the home screen, where a plain download goes nowhere. On
 * desktop the ordinary download.
 */
import { t } from '../i18n'
export async function offerPdfDownload(bytes: Uint8Array, name: string): Promise<void> {
  const blob = new Blob([bytes as BlobPart], { type: 'application/pdf' })
  const file = new File([blob], name, { type: 'application/pdf' })
  const tablet = navigator.maxTouchPoints > 1
  if (tablet && typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
    try {
      await navigator.share({ files: [file], title: name })
      return
    } catch (error) {
      // Cancelled is cancelled – everything else takes the normal route.
      if ((error as { name?: string }).name === 'AbortError') return
    }
  }
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = name
  link.click()
  window.setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/** "Skript.pdf" → "Skript – beschrieben.pdf" (user-facing suffix in the page language). */
export function annotatedExportName(name: string): string {
  const stem = name.replace(/\.pdf$/i, '').trim() || t('Dokument')
  return t(':name – beschrieben.pdf', { name: stem })
}
