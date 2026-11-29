/**
 * Preferences: appearance, accent colour (which the app icon takes too),
 * reading and accessibility (lib/reading.ts), how the workspace starts.
 *
 * Two kinds. What belongs to the person (ACCOUNT_KEYS) follows the account to
 * every device: the server stores it (App\Support\AccountPreferences), hands
 * it to the page on `<html data-prefs>` and wins over the copy here. What
 * depends on the screen – text size, the PDF column, gestures, the home
 * screen name – stays on this device only.
 */
import { DEFAULT_ACCENT, instanceAccent, isAccentId } from '../lib/accents'
import { PRODUCT_NAME, appNameOf, applyAppIcon, defaultAppName } from '../lib/app-icon'
import { HtmlData } from '../lib/dom-contract'
import { Endpoint } from '../lib/endpoints'
import { postJson } from '../lib/http'
import { READING_DEFAULTS, applyReading, sanitizeReading, type Reading } from '../lib/reading'
import { DARK_QUERY, THEME_STORAGE_KEY, applyAppearance, isThemeChoice, type ThemeChoice } from '../lib/theme'
import { Alpine } from '../livewire'

/** localStorage key – existing devices keep their choices under it. */
const STORAGE_KEY = 'notizen-einstellungen'
/** The former default name – saved on every device that ever changed a setting. */
const LEGACY_APP_NAME = 'Bluebird Notes'
/** Several clicks in a row (a slider, trying colours) go to the server as one. */
const UPLOAD_DELAY_MS = 800

/** How the assistant comes in on phones: only by a swipe from the edge, or also by its floating button. */
export type AssistantAccess = 'swipe' | 'button'
const ASSISTANT_ACCESS: readonly AssistantAccess[] = ['swipe', 'button']

export type WeekStart = 'monday' | 'sunday'
const WEEK_STARTS: readonly WeekStart[] = ['monday', 'sunday']

/** Sidebar rows that can be switched off – the same list as App\Support\AccountPreferences::SIDEBAR_ROWS. */
export const SIDEBAR_ROWS = ['inbox', 'pinned', 'calendar', 'templates', 'media', 'offline'] as const
export type SidebarRow = (typeof SIDEBAR_ROWS)[number]

export interface Prefs extends Reading {
  theme: ThemeChoice
  accent: string
  appName: string
  tourDone: boolean
  /** On the desktop: keep the notes next to a PDF open. */
  pdfNotes: boolean
  /** On phones: swipe only, or the floating button as well. Tablets and computers always have the button. */
  assistantAccess: AssistantAccess
  /** Where the workspace opens: `all`, `pinned`, `inbox`, `calendar` or `folder:ID` (the server applies it). */
  startView: string
  /** Where new notes go outside a folder – null: the top level (the server applies it). */
  defaultFolder: string | null
  /** The note list with a line of text under each title, or titles only. */
  listPreview: boolean
  spellcheck: boolean
  /** The first column of the calendar (the server draws it). */
  weekStart: WeekStart
  /** The template a daily note starts from – null: a blank note (the server applies it). */
  dailyTemplate: string | null
  /** Sidebar rows switched off, space-separated in the order of SIDEBAR_ROWS – `<html data-hide>` hides them. */
  sidebarHidden: string
  /** The latest release whose news the account has seen (ui/whats-new.ts) – empty: none yet. */
  newsSeen: string
  /** The time of the morning reminder, `HH:MM` – empty: none (the server sends it). */
  remindAt: string
  /** The reminder by mail as well – push is switched on per device (lib/push.ts). */
  remindByMail: boolean
  /** What the reminder covers. */
  remindTasks: boolean
  remindNotes: boolean
  remindInbox: boolean
}

const DEFAULTS: Prefs = {
  theme: 'system',
  // The instance's colour and name (Einstellungen → Auftritt) – Snowfox blue and Snowfox Notes unless set.
  accent: instanceAccent(),
  ...READING_DEFAULTS,
  appName: defaultAppName(),
  tourDone: false,
  pdfNotes: true,
  assistantAccess: 'swipe',
  startView: 'all',
  defaultFolder: null,
  listPreview: true,
  spellcheck: true,
  weekStart: 'monday',
  dailyTemplate: null,
  sidebarHidden: '',
  newsSeen: '',
  remindAt: '',
  remindByMail: true,
  remindTasks: true,
  remindNotes: true,
  remindInbox: true,
}

const PREF_KEYS = Object.keys(DEFAULTS) as (keyof Prefs)[]

/** Follow the account to every device – the same list as App\Support\AccountPreferences. */
export const ACCOUNT_KEYS = [
  'theme',
  'accent',
  'typeface',
  'lineWidth',
  'leading',
  'contrast',
  'motion',
  'underlineLinks',
  'tourDone',
  'startView',
  'defaultFolder',
  'listPreview',
  'spellcheck',
  'weekStart',
  'dailyTemplate',
  'sidebarHidden',
  'newsSeen',
  'remindAt',
  'remindByMail',
  'remindTasks',
  'remindNotes',
  'remindInbox',
] as const satisfies readonly (keyof Prefs)[]

type AccountKey = (typeof ACCOUNT_KEYS)[number]

/**
 * What the server holds for the account. `synced`: it has stored its choices
 * once – from then on a missing key means the default (and with it the
 * instance's colour), not whatever a device remembers.
 */
export type AccountPrefs = { [K in AccountKey]?: Prefs[K] | null } & { synced?: boolean }

const START_VIEW = /^(all|pinned|inbox|calendar|folder:[A-Za-z0-9_-]{4,64})$/
const FOLDER_ID = /^[A-Za-z0-9_-]{4,64}$/
const RELEASE_ID = /^[0-9a-z.-]{1,32}$/
const TIME = /^([01]\d|2[0-3]):[0-5]\d$/

/** Older versions stored the icon colour on its own; it now follows the accent. */
type StoredPrefs = Partial<Prefs> & { appIcon?: unknown }

/** Repairs values that are unknown (older versions, manual edits). */
export function sanitizePrefs(stored: StoredPrefs | null, legacyTheme: string | null): Prefs {
  const { appIcon, ...rest } = stored ?? {}
  const merged: Prefs = { ...DEFAULTS, ...rest }
  // Before the combined key existed only the theme was stored, on its own.
  if (!stored && isThemeChoice(legacyTheme)) merged.theme = legacyTheme
  if (!isThemeChoice(merged.theme)) merged.theme = DEFAULTS.theme
  if (!isAccentId(merged.accent)) merged.accent = DEFAULTS.accent
  // Whoever coloured the icon but kept the default accent meant that colour – it now runs through the whole app.
  if (merged.accent === DEFAULT_ACCENT && isAccentId(appIcon)) merged.accent = appIcon as string
  Object.assign(merged, sanitizeReading(merged))
  if (!ASSISTANT_ACCESS.includes(merged.assistantAccess)) merged.assistantAccess = DEFAULTS.assistantAccess
  // The app used to be called Bluebird Notes; devices that kept that default follow the new name.
  // A name never changed on the device follows the instance's – also the product name it once was saved as.
  merged.appName = [LEGACY_APP_NAME, PRODUCT_NAME].includes(merged.appName)
    ? DEFAULTS.appName
    : appNameOf(merged.appName)
  if (typeof merged.startView !== 'string' || !START_VIEW.test(merged.startView)) merged.startView = DEFAULTS.startView
  if (
    merged.defaultFolder !== null &&
    (typeof merged.defaultFolder !== 'string' || !FOLDER_ID.test(merged.defaultFolder))
  )
    merged.defaultFolder = null
  if (!WEEK_STARTS.includes(merged.weekStart)) merged.weekStart = DEFAULTS.weekStart
  if (
    merged.dailyTemplate !== null &&
    (typeof merged.dailyTemplate !== 'string' || !FOLDER_ID.test(merged.dailyTemplate))
  )
    merged.dailyTemplate = null
  merged.sidebarHidden = sidebarHiddenOf(merged.sidebarHidden)
  if (typeof merged.newsSeen !== 'string' || (merged.newsSeen !== '' && !RELEASE_ID.test(merged.newsSeen)))
    merged.newsSeen = DEFAULTS.newsSeen
  if (typeof merged.remindAt !== 'string' || (merged.remindAt !== '' && !TIME.test(merged.remindAt)))
    merged.remindAt = DEFAULTS.remindAt
  for (const key of [
    'tourDone',
    'pdfNotes',
    'listPreview',
    'spellcheck',
    'remindByMail',
    'remindTasks',
    'remindNotes',
    'remindInbox',
  ] as const) {
    if (typeof merged[key] !== 'boolean') merged[key] = DEFAULTS[key]
  }
  return merged
}

/** Known rows only, each once, in their own order – so the same choice is always the same text. */
export function sidebarHiddenOf(value: unknown): string {
  if (typeof value !== 'string') return ''
  const named = value.split(/\s+/)
  return SIDEBAR_ROWS.filter((row) => named.includes(row)).join(' ')
}

/** The list with one row switched on or off. */
export function withSidebarRow(hidden: string, row: SidebarRow, shown: boolean): string {
  const rest = hidden.split(' ').filter((name) => name !== row)
  return sidebarHiddenOf([...rest, ...(shown ? [] : [row])].join(' '))
}

/**
 * The part that goes to the server. Only what differs from the default is
 * kept there – `null` takes a key away, so whoever picks "the default" keeps
 * following the instance when its admin changes it.
 */
export function accountPrefsOf(prefs: Prefs): AccountPrefs {
  const values = Object.fromEntries(ACCOUNT_KEYS.map((key) => [key, prefs[key] === DEFAULTS[key] ? null : prefs[key]]))
  return { ...values, synced: true }
}

/** The account's choices win over this device's copy; everything else stays as the device has it. */
export function withAccountPrefs(device: Prefs, account: AccountPrefs | null): Prefs {
  if (account === null) return device
  const known = Object.fromEntries(
    ACCOUNT_KEYS.filter((key) => account.synced === true || (account[key] !== undefined && account[key] !== null)).map(
      (key) => [key, account[key] ?? DEFAULTS[key]],
    ),
  )
  return sanitizePrefs({ ...device, ...known }, null)
}

/** Does this device hold choices the account has never heard of – the very first visit after the update? */
export function hasOwnChoices(device: Prefs): boolean {
  return ACCOUNT_KEYS.some((key) => device[key] !== DEFAULTS[key])
}

/** What the server rendered for the signed-in account – null on the sign-in page. */
function serverPrefs(): AccountPrefs | null {
  const raw = document.documentElement.dataset[HtmlData.prefs]
  if (raw === undefined) return null
  try {
    const parsed = JSON.parse(raw) as unknown
    return parsed !== null && typeof parsed === 'object' ? parsed : {}
  } catch {
    return {}
  }
}

/** The plain values of the store – without its methods. */
function valuesOf(store: Prefs): Prefs {
  return Object.fromEntries(PREF_KEYS.map((key) => [key, store[key]])) as unknown as Prefs
}

function readPrefs(): Prefs {
  try {
    const stored = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null') as StoredPrefs | null
    return sanitizePrefs(stored, localStorage.getItem(THEME_STORAGE_KEY))
  } catch {
    return { ...DEFAULTS }
  }
}

interface PrefsStore extends Prefs {
  set<K extends keyof Prefs>(key: K, value: Prefs[K]): void
  shows(row: SidebarRow): boolean
  showRow(row: SidebarRow, shown: boolean): void
  save(): void
  apply(): void
  /** Takes over what the server knows about the account and sends what it is missing. */
  sync(): void
}

let uploadTimer: number | undefined
/** What the server confirmed last – an upload only goes out when something differs. */
let uploaded: string | null = null

function upload(values: AccountPrefs): void {
  const body = JSON.stringify(values)
  if (body === uploaded) return
  window.clearTimeout(uploadTimer)
  uploadTimer = window.setTimeout(() => {
    postJson(Endpoint.preferences, values)
      .then(() => (uploaded = body))
      // Offline or a hiccup: the device keeps its copy and tries again once it is back online.
      .catch(() => window.addEventListener('online', () => upload(values), { once: true }))
  }, UPLOAD_DELAY_MS)
}

export const prefs: PrefsStore = Alpine.reactive<PrefsStore>({
  ...readPrefs(),

  set(key, value) {
    ;(this as Prefs)[key] = value
    this.save()
    this.apply()
  },

  shows(row) {
    return !this.sidebarHidden.split(' ').includes(row)
  },

  showRow(row, shown) {
    this.set('sidebarHidden', withSidebarRow(this.sidebarHidden, row, shown))
  },

  save() {
    const values = valuesOf(this)
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(values))
    } catch {
      // Private mode: then the choice only lasts until the next reload.
    }
    // Signed in: the account's part goes to the server as well.
    if (serverPrefs() !== null) upload(accountPrefsOf(values))
  },

  apply() {
    applyAppearance(this.theme, this.accent)
    // Also hands the choice to the start script in the layout.
    applyReading(sanitizeReading(this))
    // The icon wears the accent colour – both lists share their ids.
    applyAppIcon(this.accent, this.appName)
    document.documentElement.dataset.list = this.listPreview ? 'preview' : 'compact'
    document.documentElement.dataset.hide = this.sidebarHidden
    document.querySelectorAll<HTMLElement>('.ProseMirror[contenteditable="true"]').forEach((editor) => {
      editor.spellcheck = this.spellcheck
    })
  },

  sync() {
    const account = serverPrefs()
    if (account === null) return
    const device = valuesOf(this)
    Object.assign(this, withAccountPrefs(device, account))
    if (account.synced === true) {
      uploaded = JSON.stringify(accountPrefsOf(this))
    } else if (!hasOwnChoices(this)) {
      // Nothing chosen anywhere yet – nothing to hand over.
      uploaded = JSON.stringify(accountPrefsOf(this))
    }
    // Not yet synced: this device's choices become the account's (once, after the update).
    this.save()
  },
})

export function installPrefs(): void {
  prefs.sync()
  prefs.apply()
  // With "Automatisch" follow the system.
  window.matchMedia(DARK_QUERY).addEventListener('change', () => {
    if (prefs.theme === 'system') prefs.apply()
  })
  // A page change takes over the new page's <html> attributes – and with them drops theme, accent and reading choices.
  document.addEventListener('livewire:navigated', () => prefs.apply())
}
