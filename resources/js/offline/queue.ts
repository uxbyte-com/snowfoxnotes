/**
 * What was written offline waits here and goes out on the next contact with
 * the server. If the note moved on there in the meantime, the server wins –
 * the offline version lands in its version history.
 */
import { Endpoint } from '../lib/endpoints'
import { postJson } from '../lib/http'
import { idb } from './idb'
import type { OfflineNote, QueuedChange, SyncResult } from './types'

/** Alpine hands over reactive proxies – IndexedDB cannot store those. */
function plain<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T
}

export async function queuedChanges(): Promise<QueuedChange[]> {
  return idb.all('queue')
}

/** Records a change and updates the local copy right away. */
export async function enqueue(change: QueuedChange, note: OfflineNote): Promise<void> {
  await idb.put('queue', plain(change))
  await idb.put('notes', plain(note))
}

export interface DeliveryOutcome {
  remaining: number
  /** Notes the server had changed meanwhile. */
  conflicts: number
}

/** Sends the queue to the server and removes what it answered for. */
export async function deliverQueue(changes: QueuedChange[]): Promise<DeliveryOutcome> {
  const result = await postJson<SyncResult>(Endpoint.offlineSync, { changes })
  for (const entry of result.results) await idb.delete('queue', entry.id)
  return {
    remaining: (await queuedChanges()).length,
    conflicts: result.results.filter((entry) => entry.status === 'conflict').length,
  }
}
