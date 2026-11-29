/**
 * Images, attachments and PDFs in the cache the service worker serves offline.
 */
import { FILE_CACHE, WorkerMessage } from '../lib/service-worker-contract'

/** File addresses before they became `/files/<id>` – entries cached under them are moved, not fetched again. */
const LEGACY_FILE_PATH = /\/dateien\/([^/]+)$/

/** Keeps exactly `urls` in the cache: drops the rest, fetches what is missing. */
export async function syncFileCache(urls: string[]): Promise<void> {
  if (!('caches' in window)) return
  const cache = await caches.open(FILE_CACHE)
  const wanted = new Set(urls)
  for (const request of await cache.keys()) {
    if (wanted.has(request.url)) continue
    await adoptLegacyEntry(cache, request, wanted)
    await cache.delete(request)
  }
  for (const address of urls) {
    if (await cache.match(address)) continue
    try {
      const response = await fetch(address, { credentials: 'same-origin' })
      if (response.ok) await cache.put(address, response)
    } catch {
      // Next refresh tries again.
    }
  }
}

/**
 * A file cached under its old address moves to the new one when it is still
 * wanted – with "everything offline" that saves downloading it all again.
 */
async function adoptLegacyEntry(cache: Cache, request: Request, wanted: Set<string>): Promise<void> {
  const url = new URL(request.url)
  const match = LEGACY_FILE_PATH.exec(url.pathname)
  if (!match) return
  url.pathname = url.pathname.slice(0, match.index) + '/files/' + match[1]
  if (!wanted.has(url.href) || (await cache.match(url.href))) return
  const response = await cache.match(request)
  if (response) await cache.put(url.href, response)
}

/** The offline view itself has to be in the cache too – the service worker fetches it. */
export function requestShellCache(): void {
  navigator.serviceWorker?.controller?.postMessage({ type: WorkerMessage.cacheShell })
}
