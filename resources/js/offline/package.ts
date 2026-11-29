/**
 * The offline copy: fetch the package for the marked notes and store it.
 */
import { Endpoint } from '../lib/endpoints'
import { postJson } from '../lib/http'
import { idb } from './idb'
import type { Mark, OfflinePackage, PackageMeta } from './types'

const EMPTY_PACKAGE: OfflinePackage = { notes: [], folders: [], covered: [], files: [] }

/** Asks the server for everything the marks cover. */
export async function fetchPackage(marks: Mark[]): Promise<OfflinePackage> {
  if (marks.some((mark) => mark.kind === 'all')) return postJson<OfflinePackage>(Endpoint.offlinePackage, { all: true })
  const notes = marks.filter((mark) => mark.kind === 'note').map((mark) => mark.id)
  const folders = marks.filter((mark) => mark.kind === 'folder').map((mark) => mark.id)
  if (notes.length + folders.length === 0) return EMPTY_PACKAGE
  return postJson<OfflinePackage>(Endpoint.offlinePackage, { notes, folders })
}

/**
 * Stores the package. Notes that still carry unsent offline changes are not
 * overwritten – the queue delivers them first.
 */
export async function storePackage(pack: OfflinePackage, syncedAt: number): Promise<PackageMeta> {
  const queued = new Set((await idb.all('queue')).map((change) => change.id))
  const unsent = (await idb.all('notes')).filter((note) => queued.has(note.id))
  await idb.replace('notes', [...pack.notes.filter((note) => !queued.has(note.id)), ...unsent])
  await idb.replace('folders', pack.folders)
  const meta: PackageMeta = {
    key: 'package',
    covered: pack.covered,
    lastSync: syncedAt,
    bytes: pack.bytes ?? 0,
    truncated: pack.truncated ?? false,
  }
  await idb.put('meta', meta)
  return meta
}

export function readPackageMeta(): Promise<PackageMeta | undefined> {
  return idb.get('meta', 'package')
}
