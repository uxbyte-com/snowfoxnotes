/**
 * A narrow, typed access to IndexedDB – for what should be available offline.
 *
 * The server stays authoritative. Here lies only a copy of the notes someone
 * explicitly marked for the road, plus the changes made without a connection
 * that still have to reach the server.
 */
import { t } from '../lib/i18n'
import type { Mark, OfflineFolder, OfflineNote, PackageMeta, QueuedChange } from './types'

/** Database name and version – existing devices hold data under them. */
const DATABASE = 'notizen-offline'
const VERSION = 1

interface StoreRecords {
  marks: Mark
  notes: OfflineNote
  folders: OfflineFolder
  queue: QueuedChange
  meta: PackageMeta
}

export type StoreName = keyof StoreRecords

const KEY_PATHS: Record<StoreName, string> = {
  marks: 'key',
  notes: 'id',
  folders: 'id',
  queue: 'id',
  meta: 'key',
}

let opening: Promise<IDBDatabase> | null = null

function openDatabase(): Promise<IDBDatabase> {
  if (opening) return opening
  opening = new Promise((resolve, reject) => {
    if (typeof indexedDB === 'undefined') {
      reject(new Error(t('IndexedDB fehlt.')))
      return
    }
    const request = indexedDB.open(DATABASE, VERSION)
    request.onupgradeneeded = () => {
      const db = request.result
      for (const [store, keyPath] of Object.entries(KEY_PATHS)) {
        if (!db.objectStoreNames.contains(store)) db.createObjectStore(store, { keyPath })
      }
    }
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error ?? new Error(t('IndexedDB ließ sich nicht öffnen.')))
  })
  opening.catch(() => {
    opening = null
  })
  return opening
}

/** Runs `work` in one transaction and resolves with the request's result once it is committed. */
async function transaction<T>(
  store: StoreName,
  mode: IDBTransactionMode,
  work: (objectStore: IDBObjectStore) => IDBRequest<T> | void,
): Promise<T | undefined> {
  const db = await openDatabase()
  return new Promise<T | undefined>((resolve, reject) => {
    const tx = db.transaction(store, mode)
    const request = work(tx.objectStore(store))
    const failed = (): void => reject(tx.error ?? new Error(t('IndexedDB-Vorgang abgebrochen.')))
    tx.oncomplete = () => resolve(request ? request.result : undefined)
    tx.onerror = failed
    tx.onabort = failed
  })
}

/** Closes the connection and deletes the whole database – for signing out. */
export async function deleteOfflineDatabase(): Promise<void> {
  if (typeof indexedDB === 'undefined') return
  const pending = opening
  opening = null
  try {
    ;(await pending)?.close()
  } catch {
    // Never opened properly – nothing to close.
  }
  await new Promise<void>((resolve) => {
    const request = indexedDB.deleteDatabase(DATABASE)
    // Blocked by another tab: the deletion finishes once that one closes – not worth waiting for here.
    request.onsuccess = request.onerror = request.onblocked = () => resolve()
  })
}

export const idb = {
  async all<S extends StoreName>(store: S): Promise<StoreRecords[S][]> {
    const records = await transaction(store, 'readonly', (s) => s.getAll() as IDBRequest<StoreRecords[S][]>)
    return records ?? []
  },

  get<S extends StoreName>(store: S, key: string): Promise<StoreRecords[S] | undefined> {
    return transaction(store, 'readonly', (s) => s.get(key) as IDBRequest<StoreRecords[S] | undefined>)
  },

  async put<S extends StoreName>(store: S, value: StoreRecords[S]): Promise<void> {
    await transaction(store, 'readwrite', (s) => {
      s.put(value)
    })
  },

  async delete(store: StoreName, key: string): Promise<void> {
    await transaction(store, 'readwrite', (s) => {
      s.delete(key)
    })
  },

  /** Replaces the whole content of a store at once. */
  async replace<S extends StoreName>(store: S, values: StoreRecords[S][]): Promise<void> {
    await transaction(store, 'readwrite', (s) => {
      s.clear()
      for (const value of values) s.put(value)
    })
  },
}
