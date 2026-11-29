/*
 * Service worker of the notes app.
 *
 * The app is server-first: the main view always comes fresh from the server.
 * The worker keeps only three things:
 *
 *  - the offline view (`/offline`) with its scripts and styles,
 *  - the built files under `/build/` (their names carry content hashes),
 *  - images, attachments and PDFs of notes someone made available offline –
 *    the page itself puts those into the file cache.
 *
 * Without a connection every page request lands in the offline view.
 *
 * Built separately (vite.sw.config.ts) into one classic script without
 * imports – a service worker registered without `type: 'module'` cannot load
 * any; the constants imported below are inlined by the bundler. The server
 * fills in __VERSION__ and __BASE__ when delivering it.
 */
import { BUILD_CACHE, FILE_CACHE, SHELL_CACHE_PREFIX, WorkerMessage } from './lib/service-worker-contract'

declare const self: ServiceWorkerGlobalScope

const VERSION = '__VERSION__'
const BASE = '__BASE__'
const SHELL_CACHE = SHELL_CACHE_PREFIX + VERSION
const SHELL_URL = BASE + '/offline'
const OFFLINE_ENTRY = 'resources/js/offline.ts'
/** Caches this worker creates itself – everything else is from earlier. */
const OWN_CACHES = [SHELL_CACHE, BUILD_CACHE, FILE_CACHE]
/** Mermaid parts are large; they come only when needed. */
const LAZY_CHUNKS = /mermaid|Diagram|cytoscape|elk|katex|tesseract/i
const FILE_PATH = /\/files\/[^/]+$/

/**
 * The last resort when not even the offline view is cached. The worker has no
 * page to read the language from (i18n.ts reads `<html lang>`), so it goes by
 * the browser's language – the only text of the worker, hence both inline.
 */
function offlineFallbackHtml(): string {
  const english = self.navigator.language.toLowerCase().startsWith('en')
  const [title, text] = english
    ? ['No connection', 'No connection. Things continue as soon as the server can be reached.']
    : ['Ohne Verbindung', 'Ohne Verbindung. Sobald der Server erreichbar ist, geht es weiter.']
  return (
    `<!doctype html><html lang="${english ? 'en' : 'de'}"><meta charset="utf-8"><title>${title}</title>` +
    `<p style="font:16px system-ui;padding:2em">${text}</p>`
  )
}

interface ManifestEntry {
  file: string
  css?: string[]
  imports?: string[]
  dynamicImports?: string[]
  /** Files a chunk refers to by URL – pdf.js's worker is only listed here. */
  assets?: string[]
}

type ViteManifest = Record<string, ManifestEntry | undefined>

/** Puts `url` into `cache` unless it is already there; failures wait for the next time. */
async function cacheOnce(cache: Cache, url: string): Promise<void> {
  if (await cache.match(url)) return
  try {
    const response = await fetch(url, { credentials: 'include' })
    if (response.ok) await cache.put(url, response)
  } catch {
    // Next time.
  }
}

/** Same-origin build files and icons the offline view links to directly. */
function linkedAssets(html: string): Set<string> {
  const assets = new Set<string>()
  for (const match of html.matchAll(/(?:src|href)="([^"]+)"/g)) {
    const href = match[1]
    if (!href) continue
    const url = new URL(href, SHELL_URL)
    const isAsset = url.pathname.includes('/build/') || /\.(png|svg|webmanifest)$/.test(url.pathname)
    if (url.origin === self.location.origin && isAsset) assets.add(url.href)
  }
  return assets
}

/** Every built file the offline entry needs, following the Vite manifest (lazy chunks for editor, pdf.js). */
function manifestFiles(manifest: ViteManifest, entry: string): Set<string> {
  const needed = new Set<string>()
  const visit = (key: string): void => {
    const chunk = manifest[key]
    if (!chunk || needed.has(chunk.file)) return
    needed.add(chunk.file)
    for (const css of chunk.css ?? []) needed.add(css)
    for (const asset of chunk.assets ?? []) needed.add(asset)
    for (const next of chunk.imports ?? []) visit(next)
    for (const next of chunk.dynamicImports ?? []) if (!LAZY_CHUNKS.test(next)) visit(next)
  }
  visit(entry)
  return needed
}

/** Every file of the current build, lazy chunks included. */
function allBuildFiles(manifest: ViteManifest): Set<string> {
  const files = new Set<string>()
  for (const chunk of Object.values(manifest)) {
    if (!chunk) continue
    files.add(chunk.file)
    for (const css of chunk.css ?? []) files.add(css)
    for (const asset of chunk.assets ?? []) files.add(asset)
  }
  return files
}

/**
 * Drops built files of earlier releases. Their names carry content hashes, so
 * every release adds new ones – left alone the cache grows until iOS evicts the
 * whole site, offline copy and unsent changes included.
 */
async function pruneBuildCache(build: Cache, manifest: ViteManifest): Promise<void> {
  const current = allBuildFiles(manifest)
  const prefix = new URL(BASE + '/build/', self.location.href).pathname
  for (const request of await build.keys()) {
    const path = new URL(request.url).pathname
    // Icons and the manifest live outside /build/ – they stay.
    if (path.startsWith(prefix) && !current.has(path.slice(prefix.length))) await build.delete(request)
  }
}

/** The offline view and everything it needs to run. */
async function cacheShell(): Promise<void> {
  const shell = await caches.open(SHELL_CACHE)
  const response = await fetch(SHELL_URL, { credentials: 'include', cache: 'no-store' })
  // Not signed in: then there is nothing to keep.
  if (!response.ok || response.redirected) return
  const html = await response.clone().text()
  await shell.put(SHELL_URL, response)

  const build = await caches.open(BUILD_CACHE)
  await Promise.all([...linkedAssets(html)].map((asset) => cacheOnce(build, asset)))
  try {
    const manifestResponse = await fetch(BASE + '/build/manifest.json', { credentials: 'include' })
    const manifest = (await manifestResponse.json()) as ViteManifest
    const files = manifestFiles(manifest, OFFLINE_ENTRY)
    await Promise.all([...files].map((file) => cacheOnce(build, BASE + '/build/' + file)))
    await pruneBuildCache(build, manifest)
  } catch {
    // Works without the manifest too – then only the directly linked files.
  }
}

/**
 * Moving away from the old app.
 *
 * The former React PWA had a Workbox worker at the same address (sw.js). It
 * kept the whole old app cached and kept serving it – including references to
 * files like assets/diagramm-….js that no longer exist on the server. Its
 * caches go here, and open pages reload once so they fetch the new app from
 * the server. Without anything old, nothing reloads.
 *
 * @returns whether caches of the old app were found
 */
async function removeForeignCaches(): Promise<boolean> {
  let migrated = false
  for (const key of await caches.keys()) {
    if (OWN_CACHES.includes(key)) continue
    const outdatedShell = key.startsWith(SHELL_CACHE_PREFIX)
    if (outdatedShell || key.startsWith('workbox-') || key === 'diagramme') {
      if (!outdatedShell) migrated = true
      await caches.delete(key)
    }
  }
  return migrated
}

async function activate(): Promise<void> {
  const migrated = await removeForeignCaches()
  await self.clients.claim()
  if (!migrated) return
  for (const client of await self.clients.matchAll({ type: 'window' })) {
    client.navigate(client.url).catch(() => undefined)
  }
}

/** Serves a range request from a complete cached response – pdf.js fetches pages one by one. */
async function rangeFrom(response: Response, header: string | null): Promise<Response> {
  const match = /bytes=(\d*)-(\d*)/.exec(header ?? '')
  if (!match) return response
  const [, start = '', end = ''] = match
  const blob = await response.blob()
  const size = blob.size
  let from = start === '' ? Math.max(0, size - Number(end)) : Number(start)
  let to = start !== '' && end !== '' ? Number(end) : size - 1
  from = Math.max(0, Math.min(from, size - 1))
  to = Math.max(from, Math.min(to, size - 1))
  return new Response(blob.slice(from, to + 1), {
    status: 206,
    headers: {
      'Content-Type': response.headers.get('Content-Type') ?? 'application/octet-stream',
      'Content-Range': `bytes ${from}-${to}/${size}`,
      'Content-Length': String(to - from + 1),
      'Accept-Ranges': 'bytes',
    },
  })
}

/** Pages: always the server first – without a connection the offline view. */
async function navigate(request: Request): Promise<Response> {
  try {
    return await fetch(request)
  } catch {
    const shell = await caches.match(SHELL_URL, { cacheName: SHELL_CACHE })
    return shell ?? new Response(offlineFallbackHtml(), { headers: { 'Content-Type': 'text/html; charset=utf-8' } })
  }
}

/** Built files never change – a new version has a new name. */
/** An app icon with the stamp of its drawing – it never changes under that address, so the cache may keep it. */
function isStampedIcon(url: URL): boolean {
  return url.searchParams.has('v') && /\/(favicon|apple-touch-icon|icon)-[^/]+\.(svg|png)$/.test(url.pathname)
}

async function buildFile(request: Request): Promise<Response> {
  const cache = await caches.open(BUILD_CACHE)
  const hit = await cache.match(request)
  if (hit) return hit
  const response = await fetch(request)
  // A full quota only means the file is fetched again next time.
  if (response.ok) void cache.put(request, response.clone()).catch(() => undefined)
  return response
}

/**
 * Note files: from the cache when made available offline – otherwise from the
 * server. Attachments open as a page of their own (a navigation), so a miss
 * there takes the page route with its offline fallback.
 */
async function noteFile(request: Request, url: URL): Promise<Response> {
  const cache = await caches.open(FILE_CACHE)
  const hit = await cache.match(url.href)
  if (hit) return rangeFrom(hit, request.headers.get('Range'))
  return request.mode === 'navigate' ? navigate(request) : fetch(request)
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    cacheShell()
      .catch(() => undefined)
      .then(() => self.skipWaiting()),
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(activate())
})

self.addEventListener('message', (event) => {
  const data = event.data as { type?: unknown } | null
  if (data?.type === WorkerMessage.cacheShell) event.waitUntil(cacheShell().catch(() => undefined))
})

self.addEventListener('fetch', (event) => {
  const request = event.request
  if (request.method !== 'GET') return
  const url = new URL(request.url)
  if (url.origin !== self.location.origin || !url.href.startsWith(BASE)) return

  // Files first: an attachment opened in its own tab is a navigation too.
  if (FILE_PATH.test(url.pathname)) event.respondWith(noteFile(request, url))
  else if (request.mode === 'navigate') event.respondWith(navigate(request))
  else if (url.pathname.includes('/build/') || isStampedIcon(url)) event.respondWith(buildFile(request))
})

interface Reminder {
  title: string
  body: string
  url: string
}

/**
 * The morning reminder. The push message is empty (App\Services\Push\PushSender):
 * what to show comes fresh from the server, as the signed-in account sees
 * it. Without a connection or a session there is still a notification – the
 * browsers demand one for every message.
 */
async function showReminder(): Promise<void> {
  const english = self.navigator.language.toLowerCase().startsWith('en')
  let reminder: Reminder = {
    title: 'Snowfox Notes',
    body: english ? 'Something is waiting for you today.' : 'Heute wartet etwas auf dich.',
    url: BASE + '/?ansicht=calendar',
  }
  try {
    const response = await fetch(BASE + '/reminder', {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
    })
    if (response.ok) reminder = { ...reminder, ...((await response.json()) as Partial<Reminder>) }
  } catch {
    // Offline – the general line above.
  }
  await self.registration.showNotification(reminder.title, {
    body: reminder.body,
    // A newer reminder replaces an unread older one instead of piling up.
    tag: 'snowfox-reminder',
    icon: BASE + '/apple-touch-icon.png',
    data: { url: reminder.url },
  })
}

self.addEventListener('push', (event) => {
  event.waitUntil(showReminder())
})

/** A tap opens the calendar or the inbox – in a window that is open already, if there is one. */
self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const data = event.notification.data as { url?: unknown } | null
  const target = typeof data?.url === 'string' && data.url.startsWith(self.location.origin) ? data.url : BASE + '/'
  event.waitUntil(
    (async () => {
      const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      const open = windows.find((client) => client.url.startsWith(self.location.origin + BASE))
      if (open) {
        await open.navigate(target).catch(() => undefined)
        await open.focus()
        return
      }
      await self.clients.openWindow(target)
    })(),
  )
})

export {}
