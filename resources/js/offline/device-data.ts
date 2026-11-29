/**
 * What an account leaves on a device: the offline copy (IndexedDB), the cached
 * files and the offline view in the service worker's caches, PDF annotations
 * that have not reached the server yet.
 *
 * All of it belongs to the account that put it there. Signing out removes it –
 * otherwise anyone holding the device could read it in airplane mode – and if
 * another account signs in on the device, the previous one's data goes before
 * anything is delivered: its offline changes must not reach the server under
 * the new name. Device preferences (appearance, font …) stay.
 */
import { AnnotationBackup } from '../pdf/annotation-backup'
import { HtmlData } from '../lib/dom-contract'
import { FILE_CACHE, SHELL_CACHE_PREFIX } from '../lib/service-worker-contract'
import { deleteOfflineDatabase } from './idb'

/** localStorage key: which account the data on this device belongs to. */
const OWNER_KEY = 'notizen-konto'

/** The signed-in account, as the layout renders it on `<html>`; empty in the offline view. */
function currentAccount(): string {
  return document.documentElement.dataset[HtmlData.account] ?? ''
}

export async function wipeDeviceData(): Promise<void> {
  await deleteOfflineDatabase()
  AnnotationBackup.clearAll()
  if ('caches' in window) {
    for (const name of await caches.keys()) {
      if (name === FILE_CACHE || name.startsWith(SHELL_CACHE_PREFIX)) await caches.delete(name)
    }
  }
  try {
    localStorage.removeItem(OWNER_KEY)
  } catch {
    // Blocked storage – no owner was recorded either.
  }
}

/**
 * Called before the offline copy is touched: wipes the data of a different
 * account and records the current one. Devices from before this check have no
 * owner yet – their data is taken to be the current account's.
 */
export async function claimDeviceData(): Promise<void> {
  const account = currentAccount()
  if (account === '') return
  let owner: string | null
  try {
    owner = localStorage.getItem(OWNER_KEY)
  } catch {
    return
  }
  if (owner !== null && owner !== account) await wipeDeviceData()
  try {
    localStorage.setItem(OWNER_KEY, account)
  } catch {
    // Private mode: then there is no lasting offline copy to protect either.
  }
}
