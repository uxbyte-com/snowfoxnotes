/**
 * Push messages on this device, for the morning reminder. The server sends
 * empty messages (App\Services\Push\PushSender); the service worker asks it
 * what to show (sw.ts). Push is a matter of the device: every phone and
 * browser is switched on by itself, the reminder's other settings follow the
 * account (stores/prefs.ts).
 */
import { Endpoint } from './endpoints'
import { deleteJson, postJson } from './http'

/**
 * - `unsupported`: this browser has no push at all
 * - `install`: an iPhone or iPad – push only works once Snowfox is on the home screen
 * - `denied`: the browser blocks notifications for this site
 */
export type PushState = 'unsupported' | 'install' | 'denied' | 'off' | 'on'

function supported(): boolean {
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
}

/** Safari on iPhone and iPad offers push only to web apps added to the home screen. */
function needsInstall(): boolean {
  const apple =
    /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
  const standalone = (navigator as Navigator & { standalone?: boolean }).standalone === true
  return apple && !standalone
}

async function subscription(): Promise<PushSubscription | null> {
  const registration = await navigator.serviceWorker.getRegistration()
  return (await registration?.pushManager.getSubscription()) ?? null
}

export async function pushState(): Promise<PushState> {
  if (!supported()) return needsInstall() ? 'install' : 'unsupported'
  if (Notification.permission === 'denied') return 'denied'
  try {
    return (await subscription()) !== null ? 'on' : 'off'
  } catch {
    return 'off'
  }
}

/** The key the server signs with, as `applicationServerKey` wants it. */
export function keyBytes(base64url: string): Uint8Array<ArrayBuffer> {
  const base64 = base64url
    .replace(/-/g, '+')
    .replace(/_/g, '/')
    .padEnd(Math.ceil(base64url.length / 4) * 4, '=')
  const binary = atob(base64)
  const bytes = new Uint8Array(new ArrayBuffer(binary.length))
  for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i)
  return bytes
}

/** Asks for permission, subscribes with the instance's key and tells the server. */
export async function enablePush(publicKey: string): Promise<PushState> {
  if (!supported()) return pushState()
  if ((await Notification.requestPermission()) !== 'granted') return pushState()
  const registration = await navigator.serviceWorker.ready
  // A subscription made with another key (an instance that made new keys) would be refused.
  await (await registration.pushManager.getSubscription())?.unsubscribe()
  const created = await registration.pushManager.subscribe({
    userVisibleOnly: true,
    applicationServerKey: keyBytes(publicKey),
  })
  await postJson(Endpoint.push, { endpoint: created.endpoint })
  return 'on'
}

export async function disablePush(): Promise<PushState> {
  const current = await subscription()
  if (current) {
    await deleteJson(Endpoint.push, { endpoint: current.endpoint }).catch(() => undefined)
    await current.unsubscribe()
  }
  return pushState()
}
