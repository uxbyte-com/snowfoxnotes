/**
 * Signing out – and deleting one's account: first the account's data leaves
 * the device (see offline/device-data.ts) – with a warning if some of it
 * never reached the server.
 */
import { count, t } from '../lib/i18n'
import { wipeDeviceData } from '../offline/device-data'
import { offline } from '../offline/store'
import { AnnotationBackup } from '../pdf/annotation-backup'
import { confirmDialog } from '../ui/dialog'

/** What is still waiting on this device, as a sentence – or null when nothing is. */
function unsentSummary(): string | null {
  const notes =
    offline.pending > 0 ? count(offline.pending, 'offline geänderte Notiz', 'offline geänderte Notizen') : null
  const annotations = AnnotationBackup.anyPending() ? t('PDF-Anmerkungen') : null
  if (notes !== null && annotations !== null) return t(':notes und :annotations', { notes, annotations })
  return notes ?? annotations
}

/** Asked first – for steps that cannot be undone, like deleting the account. */
interface Confirmation {
  title: string
  text: string
  confirmLabel: string
}

export function logoutForm(confirmation?: Confirmation): { submit(form: HTMLFormElement): Promise<void> } {
  return {
    async submit(form) {
      if (confirmation !== undefined && !(await confirmDialog(confirmation))) return
      const unsent = unsentSummary()
      if (unsent !== null) {
        const confirmed = await confirmDialog({
          title: t('Trotzdem abmelden?'),
          text: t('Noch nicht beim Server angekommen: :unsent. Beim Abmelden wird das auf diesem Gerät gelöscht.', {
            unsent,
          }),
          confirmLabel: t('Abmelden und löschen'),
        })
        if (!confirmed) return
      }
      // Signing out must work even if cleaning up fails (blocked storage, private mode).
      await wipeDeviceData().catch(() => undefined)
      form.submit()
    },
  }
}
