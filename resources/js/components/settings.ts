/**
 * The settings page in the browser: which half is in front on phones, plus
 * the option lists for device settings that live only here in the browser.
 */
import { ACCENTS } from '../lib/accents'
import { defaultAppName } from '../lib/app-icon'
import { sleep } from '../lib/async'
import { QueryParam, queryParam } from '../lib/dom-contract'
import { Endpoint, Page } from '../lib/endpoints'
import type { PdfTextProgress } from '../lib/events'
import { isMarkdownFile, parseMarkdownFile } from '../lib/import-markdown'
import { formatBytes, joinParts } from '../lib/format'
import { postJson } from '../lib/http'
import { count, t } from '../lib/i18n'
import { pumpPdfText } from '../lib/pdf-text'
import { disablePush, enablePush, pushState, type PushState } from '../lib/push'
import { CONTRASTS, FONT_SIZES, LEADINGS, LINE_WIDTHS, LINE_WIDTH_PX, MOTIONS, TYPEFACES } from '../lib/reading'
import { THEME_OPTIONS } from '../lib/theme'
import { uploadFile } from '../lib/upload'
import { url } from '../lib/urls'
import { COMPACT_QUERY } from '../lib/viewport'
import { offline } from '../offline/store'
import { prefs } from '../stores/prefs'
import type { AlpineThis } from '../types/alpine'
import type { LivewireComponent } from '../types/livewire'
import { openShortcuts } from '../ui/shortcuts'
import { errorMessage } from '../lib/errors'

/** After installing an update the page polls this long for the new version … */
const VERSION_WAIT_MS = 12_000
/** … at this interval. */
const VERSION_POLL_MS = 1500

interface SettingsState {
  compact: boolean
  showPanel: boolean
  themes: typeof THEME_OPTIONS
  typefaces: typeof TYPEFACES
  fontSizes: typeof FONT_SIZES
  lineWidths: typeof LINE_WIDTHS
  leadings: typeof LEADINGS
  contrasts: typeof CONTRASTS
  motions: typeof MOTIONS
  accents: typeof ACCENTS
  updateProgress: number | null
  updateRunning: boolean
  /** Share of an export uploaded so far – null when none is on its way. */
  importUpload: number | null
  importRunning: boolean
  /** Push on this device – null while it is being found out. */
  push: PushState | null
  pushBusy: boolean
  /** What "Ausprobieren" did – null before. */
  reminderOutcome: string | null
}

interface SettingsMethods {
  init(this: This): void
  offlineSummary(): string
  previewMeasure(this: This): string
  /** The instance's name – what the home screen name falls back to. */
  defaultAppName(): string
  pumpPdfText(): void
  pdfTextSummary(live: Pick<PdfTextProgress, 'done' | 'pending' | 'failed' | 'error'>): string
  openShortcuts(): void
  openWhatsNew(): void
  togglePush(this: This, publicKey: string): Promise<void>
  testReminder(this: This): Promise<void>
  uploadUpdate(wire: LivewireComponent, file: File | undefined, onProgress: (share: number) => void): Promise<void>
  waitForVersion(from: string): Promise<void>
  importMarkdown(wire: LivewireComponent, files: File[]): Promise<void>
  uploadImport(wire: LivewireComponent, file: File | undefined, onProgress: (share: number) => void): Promise<void>
  runImport(this: This, wire: LivewireComponent): Promise<void>
}

type This = AlpineThis<SettingsState & SettingsMethods>

async function fetchAppVersion(): Promise<string | null> {
  try {
    const response = await fetch(url(Endpoint.appVersion), { cache: 'no-store', credentials: 'same-origin' })
    if (!response.ok) return null
    const { version } = (await response.json()) as { version?: unknown }
    return typeof version === 'string' ? version : null
  } catch {
    // The server is swapping right now – ask again shortly.
    return null
  }
}

export function settingsPage(): SettingsState & SettingsMethods {
  return {
    compact: window.matchMedia(COMPACT_QUERY).matches,
    showPanel: false,
    themes: THEME_OPTIONS,
    typefaces: TYPEFACES,
    fontSizes: FONT_SIZES,
    lineWidths: LINE_WIDTHS,
    leadings: LEADINGS,
    contrasts: CONTRASTS,
    motions: MOTIONS,
    accents: ACCENTS,
    updateProgress: null,
    updateRunning: false,
    importUpload: null,
    importRunning: false,
    push: null,
    pushBusy: false,
    reminderOutcome: null,

    init() {
      window.matchMedia(COMPACT_QUERY).addEventListener('change', (event) => (this.compact = event.matches))
      // With a section in the address go straight there – on phones too.
      this.showPanel = queryParam(QueryParam.section) !== null
      void pushState().then((state) => (this.push = state))
    },

    async togglePush(publicKey) {
      this.pushBusy = true
      try {
        this.push = this.push === 'on' ? await disablePush() : await enablePush(publicKey)
      } catch {
        this.push = await pushState()
      } finally {
        this.pushBusy = false
      }
    },

    /** The reminder right now – to see what it looks like and that it arrives. */
    async testReminder() {
      this.reminderOutcome = t('Einen Moment …')
      try {
        const sent = await postJson<{ empty: boolean; mail?: boolean; push?: number }>(Endpoint.reminderTest, {})
        this.reminderOutcome = sent.empty
          ? t('Für heute steht nichts an – also gäbe es auch keine Erinnerung.')
          : joinParts(
              [
                sent.mail && t('Per E-Mail verschickt.'),
                (sent.push ?? 0) > 0 &&
                  count(sent.push ?? 0, 'An :count Gerät geschickt.', 'An :count Geräte geschickt.'),
              ],
              ' ',
            ) || t('Weder E-Mail noch Push sind eingeschaltet.')
      } catch {
        this.reminderOutcome = t('Der Server war nicht erreichbar.')
      }
    },

    defaultAppName,

    /** The caption of the reading preview: size, line spacing and how wide the text column runs. */
    previewMeasure() {
      const label = <T extends { id: string; label: string }>(options: readonly T[], id: string) =>
        options.find((option) => option.id === id)?.label ?? ''
      return joinParts([
        label(FONT_SIZES, prefs.fontSize),
        t('Zeilenabstand :leading', { leading: label(LEADINGS, prefs.leading).toLowerCase() }),
        this.compact
          ? t('volle Breite am Handy')
          : t('Zeilen bis :width px', { width: LINE_WIDTH_PX[prefs.lineWidth] }),
      ])
    },

    offlineSummary() {
      const state = offline.state
      if (state.busy) return t('Wird aufgefrischt …')
      if (!offline.everything && offline.count === 0) return t('Auf diesem Gerät liegt nichts für unterwegs bereit.')
      const covered = state.covered.length
      return joinParts([
        !offline.everything && t(':count markiert', { count: offline.count }),
        count(covered, ':count Notiz bereit', ':count Notizen bereit'),
        state.bytes > 0 && t('Dateien :size', { size: formatBytes(state.bytes) }),
        state.truncated && t('die ältesten fehlen'),
      ])
    },

    /** Pushes text recognition along; the page shows the progress. */
    pumpPdfText() {
      void pumpPdfText()
    },

    pdfTextSummary(live) {
      return joinParts([
        count(live.done, 'PDF gelesen', 'PDFs gelesen'),
        live.pending > 0 && t(':count in Arbeit', { count: live.pending }),
        live.failed > 0 && t(':count fehlgeschlagen', { count: live.failed }),
        live.error && t('zuletzt: :error', { error: live.error }),
      ])
    },

    openShortcuts() {
      openShortcuts()
    },

    /** "Ausprobieren" leads out of the settings into the workspace's view. */
    openWhatsNew() {
      void import('../ui/whats-new').then(({ showLatestNews }) =>
        showLatestNews((view) =>
          window.location.assign(url(`${Page.home}?${QueryParam.view}=${encodeURIComponent(view)}`)),
        ),
      )
    },

    /**
     * Uploads the update package in chunks and lets the server verify it.
     * `wire` is the System section's component (the caller's `$wire`).
     */
    async uploadUpdate(wire, file, onProgress) {
      if (!file) return
      try {
        const stored = await uploadFile(file, file.name, 'update', onProgress)
        onProgress(1)
        await wire.call('prepareUpdate', stored.id)
      } catch (error) {
        await wire.set('problem', errorMessage(error, t('Das Hochladen ist fehlgeschlagen.')))
      }
    },

    /**
     * Reloads after installing. The swap happens at the end of the same
     * request, so the answer only arrives afterwards – usually the new
     * version is there at once. The page still asks for a few seconds in
     * case the server stumbles briefly. If the swap failed, the page says so
     * after reloading.
     */
    async waitForVersion(from) {
      const started = Date.now()
      while (Date.now() - started < VERSION_WAIT_MS) {
        await sleep(VERSION_POLL_MS)
        const version = await fetchAppVersion()
        if (version !== null && version !== from) break
      }
      window.location.assign(url(Page.settingsSection('system')))
    },

    /** `wire` is the Backup section's component (the caller's `$wire`). */
    async importMarkdown(wire, files) {
      const parsed = await Promise.all(
        files.filter(isMarkdownFile).map(async (file) => parseMarkdownFile(await file.text(), file.name)),
      )
      if (parsed.length > 0) await wire.call('importMarkdown', parsed)
    },

    /** An export of Obsidian, Notion or Evernote, in chunks – the server then says what is in it. */
    async uploadImport(wire, file, onProgress) {
      if (!file) return
      try {
        const stored = await uploadFile(file, file.name, 'import', onProgress)
        onProgress(1)
        await wire.call('prepareImport', stored.id)
      } catch (error) {
        await wire.set('problem', errorMessage(error, t('Das Hochladen ist fehlgeschlagen.')))
      }
    },

    /**
     * Imports step by step: each call does a few seconds' worth on the server
     * (App\Services\Import\Importer) and renders the progress.
     */
    async runImport(wire) {
      this.importRunning = true
      try {
        while (!(await wire.call('runImport'))) {
          // The next step starts right away – the server keeps its own pace.
        }
      } catch (error) {
        await wire.set('problem', errorMessage(error, t('Das Einlesen ist fehlgeschlagen.')))
      } finally {
        this.importRunning = false
      }
    },
  }
}
