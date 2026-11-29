/**
 * The home screen icon – and its name.
 *
 * Whoever has the app twice on one device (work and private, two servers)
 * would otherwise see the same blue sheet twice. That is why the icon takes
 * the accent colour chosen on the device; the matching images ship with the
 * app in `public/` (one per entry of resources/data/app-icons.json, which has
 * the same ids as lib/accents.ts).
 *
 * The operating system reads icon and name only at the moment the app is put
 * on the home screen – from the page's `link` and `meta` tags. So they are
 * rewritten here and mirrored into localStorage, so the start script in
 * layouts/partials/theme-boot.blade.php sets them before anyone taps "Add to Home Screen".
 * An icon already placed does not change; it has to be added again.
 *
 * An instance with a logo of its own (Einstellungen → Auftritt) shows that
 * instead – in the page and as favicon; its name is the default name.
 */
import ICON_COLORS from '../../data/app-icons.json'
import { HtmlData } from './dom-contract'
import { localized } from './i18n'
import { url } from './urls'

export interface AppIcon {
  id: string
  /** The name in the page language (German in the file, English from `en`). */
  label: string
  /** The English name. */
  en: string
  /** Start and end of the gradient – for the preview in the settings. */
  from: string
  to: string
  /** Stamp of the drawing – part of every address, so a changed icon is not taken from the cache. */
  v: string
}

export const APP_ICONS: AppIcon[] = ICON_COLORS.map(localized)
export const DEFAULT_APP_ICON = 'blue'
export const PRODUCT_NAME = 'Snowfox Notes'

/** The instance's name – the default for the home screen and the sidebar. */
export function defaultAppName(): string {
  return document.documentElement.dataset[HtmlData.brandName]?.trim() || PRODUCT_NAME
}

function brandLogo(): string | undefined {
  return document.documentElement.dataset[HtmlData.brandLogo] || undefined
}
/** The name may be this long – iOS shows only about a dozen characters anyway. */
const APP_NAME_MAX = 20
/** localStorage key – read by the start script in layouts/partials/theme-boot.blade.php. */
const APP_ICON_STORAGE_KEY = 'notizen-symbol'

/** A file of the icon in that colour, with its stamp. */
function iconFile(id: string, file: string): string {
  const stamp = APP_ICONS.find((icon) => icon.id === id)?.v ?? ''
  return `${url(file)}?v=${stamp}`
}

/** The icon as an image – the favicon of that colour. */
function appIconUrl(iconId: string): string {
  const id = isAppIconId(iconId) ? iconId : DEFAULT_APP_ICON
  return iconFile(id, `favicon-${id}.svg`)
}

export function isAppIconId(value: unknown): value is string {
  return typeof value === 'string' && APP_ICONS.some((icon) => icon.id === value)
}

/** A name for the icon: trimmed, shortened, never empty. */
export function appNameOf(value: unknown): string {
  const name = typeof value === 'string' ? value.trim().slice(0, APP_NAME_MAX) : ''
  return name || defaultAppName()
}

/**
 * Writes icon and name into the page.
 *
 * Safari takes `apple-touch-icon` and the title from `meta`, Android the
 * manifest – there is one per colour (routes/web.php serves them). The name
 * does not apply there; Android keeps calling the app "Snowfox Notes".
 */
export function applyAppIcon(iconId: string, name: string): void {
  const id = isAppIconId(iconId) ? iconId : DEFAULT_APP_ICON
  const title = appNameOf(name)
  const setAttribute = (selector: string, attribute: string, value: string): void =>
    document.querySelector(selector)?.setAttribute(attribute, value)
  const logo = brandLogo()
  setAttribute('link[rel="apple-touch-icon"]', 'href', logo ?? iconFile(id, `apple-touch-icon-${id}.png`))
  setAttribute('link[rel="icon"]', 'href', logo ?? iconFile(id, `favicon-${id}.svg`))
  setAttribute('link[rel="manifest"]', 'href', iconFile(id, `manifest-${id}.webmanifest`))
  setAttribute('meta[name="apple-mobile-web-app-title"]', 'content', title)
  // The brand at the top of sidebar, sign-in and offline view (.app-icon) – the start script sets it before the first paint.
  document.documentElement.style.setProperty('--app-icon', `url("${logo ?? appIconUrl(id)}")`)

  try {
    window.localStorage.setItem(APP_ICON_STORAGE_KEY, JSON.stringify({ id, name: title }))
  } catch {
    // Private mode: then it stays blue until the app has loaded.
  }
}
