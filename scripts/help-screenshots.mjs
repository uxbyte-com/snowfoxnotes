/**
 * Drives a running showcase instance through every screen the manual shows
 * and stores each one as <out-dir>/<name>.webp. Started by
 * scripts/help-screenshots.sh, which also sets up the instance.
 *
 * Usage: node scripts/help-screenshots.mjs <base-url> <sqlite> <out-dir> [name …]
 *
 * With names only those images are written; all steps still run, as later
 * screens build on earlier ones (an offline mark, a fresh note).
 */
import { writeFile } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { chromium } from 'playwright'

const [base, databasePath, outDir, ...only] = process.argv.slice(2)
if (!base || !databasePath || !outDir) {
  console.error('Usage: node scripts/help-screenshots.mjs <base-url> <sqlite> <out-dir> [name …]')
  process.exit(2)
}

const PASSWORD = 'geheim1234'
/** Desktop shots are taken at twice the size and scaled down to this width. */
const MAX_WIDTH = 1800
const WEBP_QUALITY = 0.82

const database = new DatabaseSync(databasePath, { readOnly: true })
const folderId = (name) => database.prepare('select id from folders where name = ?').get(name)?.id
const noteId = (title) => database.prepare('select id from notes where title = ?').get(title)?.id
const noteUrl = (folder, title) => `/?ansicht=folder:${folderId(folder)}&notiz=${noteId(title)}`

const browser = await chromium.launch()
const converter = await browser.newPage()
const problems = []
let written = 0

/* ---------- Helpers ---------- */

async function signIn({ width = 1280, height = 800, theme = 'light', phone = false, user = 'Dennis' } = {}) {
  const context = await browser.newContext({
    viewport: { width, height },
    deviceScaleFactor: 2,
    colorScheme: theme,
    isMobile: phone,
    hasTouch: phone,
  })
  const page = await context.newPage()
  page.on('pageerror', (error) => problems.push(`page error: ${error.message}`))
  await page.goto(`${base}/anmelden`)
  await page.evaluate((chosen) => {
    // Tour and the news of the latest update would cover every screen; `newsSeen` sorts after every release.
    localStorage.setItem('notizen-einstellungen', JSON.stringify({ tourDone: true, newsSeen: 'zzz', theme: chosen }))
  }, theme)
  await page.fill('input[autocomplete="username"]', user)
  await page.fill('input[type="password"]', PASSWORD)
  await page.click('button[type="submit"]')
  await page.waitForURL(`${base}/`)
  await page.waitForTimeout(1200)
  return page
}

async function open(page, path, settle = 1600) {
  await page.goto(base + path)
  await page.waitForTimeout(settle)
}

async function toWebp(png) {
  const data = await converter.evaluate(
    async ({ source, maxWidth, quality }) => {
      const image = new Image()
      image.src = `data:image/png;base64,${source}`
      await image.decode()
      const scale = Math.min(1, maxWidth / image.width)
      const canvas = document.createElement('canvas')
      canvas.width = Math.round(image.width * scale)
      canvas.height = Math.round(image.height * scale)
      const context = canvas.getContext('2d')
      context.imageSmoothingQuality = 'high'
      context.drawImage(image, 0, 0, canvas.width, canvas.height)
      return canvas.toDataURL('image/webp', quality).split(',')[1]
    },
    { source: png.toString('base64'), maxWidth: MAX_WIDTH, quality: WEBP_QUALITY },
  )
  return Buffer.from(data, 'base64')
}

/** Brings the screen up with `show`, saves it and tidies up with `after`. */
async function shot(page, name, show, after = async () => {}) {
  try {
    await show()
    if (only.length === 0 || only.includes(name)) {
      await writeFile(`${outDir}/${name}.webp`, await toWebp(await page.screenshot()))
      written++
      console.log(`✓ ${name}`)
    }
    await after()
  } catch (error) {
    problems.push(`${name}: ${error.message.split('\n')[0]}`)
  }
}

const escape = (page) => () => page.keyboard.press('Escape')
const menuItem = (label) => `.menu .menu__item:has-text("${label}")`

/* ---------- Desktop ---------- */

const relaunch = noteUrl('Projekte', 'Relaunch Website')
let page = await signIn()

await shot(page, 'uebersicht', () => open(page, relaunch, 2500))
await shot(
  page,
  'neu-menue',
  async () => {
    await page.click('.create-button')
    await page.waitForTimeout(500)
    await page.hover(menuItem('Notiz in Ordner'))
    await page.waitForTimeout(500)
  },
  escape(page),
)
await shot(page, 'editor', () => open(page, noteUrl('Rezepte', 'Tomatensuppe'), 2500))
await shot(page, 'diagramm', () => open(page, noteUrl('Projekte', 'Ablauf Bestellung'), 3500))
await shot(page, 'aufdecken', async () => {
  await open(page, noteUrl('Ideen', 'Spanisch – Lektion 4'), 2000)
  await page.locator('.spoiler__toggle').first().click()
  await page.waitForTimeout(400)
})
await shot(
  page,
  'notiz-menue',
  async () => {
    await page.click('button[aria-label="Weitere Optionen"]')
    await page.waitForTimeout(500)
  },
  escape(page),
)
await shot(
  page,
  'ordner-menue',
  async () => {
    await open(page, '/')
    await page.click('.row--folder:has-text("Reisen")', { button: 'right' })
    await page.waitForTimeout(500)
  },
  escape(page),
)
await shot(page, 'suche', async () => {
  await open(page, '/')
  await page.fill('.search__input', 'Kaution')
  await page.waitForTimeout(1800)
})
await shot(
  page,
  'sortieren',
  async () => {
    await open(page, '/')
    await page.click('button[aria-label="Sortierung"]')
    await page.waitForTimeout(500)
  },
  escape(page),
)
await shot(page, 'auswahl', async () => {
  await open(page, '/')
  await page.click('button[aria-label="Mehrere auswählen"]')
  await page.waitForTimeout(400)
  await page.click('.note-card >> nth=2')
  await page.click('.note-card >> nth=3')
  await page.waitForTimeout(400)
})
await shot(page, 'mediathek', () => open(page, '/?ansicht=media'))
await shot(page, 'kalender', () => open(page, '/?ansicht=calendar', 2000))
await shot(
  page,
  'kalender-woche',
  async () => {
    await page.click('.calendar__views .segmented__option:has-text("Woche")')
    await page.waitForTimeout(1200)
  },
  async () => {
    await page.click('.calendar__views .segmented__option:has-text("Monat")')
    await page.waitForTimeout(800)
  },
)
await shot(page, 'vorlagen', () => open(page, '/?ansicht=templates&bereich=available', 2500))
await shot(page, 'posteingang', () => open(page, '/?ansicht=inbox'))
await shot(page, 'papierkorb', () => open(page, '/?ansicht=trash'))
await shot(page, 'pdf', () => open(page, noteUrl('Dokumente', 'Mietvertrag Musterstraße 12'), 4500))
await shot(
  page,
  'pdf-schreiben',
  async () => {
    await page.click('.pdf__edit')
    await page.waitForTimeout(3000)
  },
  async () => {
    await page.keyboard.press('Escape')
    await page.waitForTimeout(600)
  },
)
await shot(
  page,
  'versionen',
  async () => {
    await open(page, relaunch, 2500)
    await page.click('button[aria-label="Weitere Optionen"]')
    await page.click(menuItem('Versionen'))
    await page.waitForTimeout(1200)
  },
  escape(page),
)
await shot(
  page,
  'verweis',
  async () => {
    await open(page, relaunch, 2500)
    await page.click('.ProseMirror')
    await page.keyboard.press('Meta+Shift+k')
    await page.waitForTimeout(500)
    await page.keyboard.type('Weekly')
    await page.waitForTimeout(1200)
  },
  escape(page),
)
await shot(
  page,
  'assistent',
  async () => {
    await open(page, relaunch, 2500)
    await page.click('.ai-fab')
    await page.waitForTimeout(900)
  },
  escape(page),
)
await shot(
  page,
  'tastenkuerzel',
  async () => {
    await open(page, '/')
    await page.keyboard.press('Meta+/')
    await page.waitForTimeout(500)
  },
  escape(page),
)
const settings = {
  'einstellungen-konto': 'account',
  'einstellungen-mitglieder': 'members',
  'einstellungen-einladungen': 'invites',
  'einstellungen-mcp': 'mcp',
  'einstellungen-darstellung': 'appearance',
  'einstellungen-lesen': 'reading',
  'einstellungen-bedienungshilfen': 'accessibility',
  'einstellungen-geraet': 'device',
  'einstellungen-texterkennung': 'ocr',
  'einstellungen-assistent': 'ai',
  'einstellungen-daten': 'data',
  'einstellungen-sichern': 'backup',
  'einstellungen-system': 'system',
}
for (const [name, section] of Object.entries(settings)) {
  await shot(page, name, () => open(page, `/einstellungen?bereich=${section}`, 1500))
}
// An AI app asks for access: the consent page, as claude.ai or ChatGPT lead there.
await shot(page, 'oauth-zustimmung', async () => {
  const client = await page.evaluate(async (url) => {
    const response = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ client_name: 'Claude', redirect_uris: ['https://claude.ai/api/mcp/auth_callback'] }),
    })
    return (await response.json()).client_id
  }, `${base}/oauth/register`)
  const query = new URLSearchParams({
    response_type: 'code',
    client_id: client,
    redirect_uri: 'https://claude.ai/api/mcp/auth_callback',
    code_challenge: 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
    code_challenge_method: 'S256',
    scope: 'notes:read notes:write',
  })
  await open(page, `/oauth/authorize?${query}`, 1200)
})
// A key just created – with the guide for entering it.
await shot(page, 'einstellungen-verbindungen', async () => {
  await open(page, '/einstellungen?bereich=connections', 1500)
  await page.fill('input[aria-label="Name des Schlüssels"]', 'Claude am Laptop')
  await page.click('button:has-text("Schlüssel erstellen")')
  await page.waitForTimeout(1200)
})
await shot(page, 'offline-verwalten', async () => {
  await open(page, '/')
  await page.click('.row--folder:has-text("Reisen")', { button: 'right' })
  await page.click(menuItem('Offline verfügbar'))
  await page.waitForTimeout(3000)
  await open(page, '/einstellungen?bereich=device', 1500)
  await page.evaluate(() => document.querySelector('.settings__scroll')?.scrollBy(0, 2000))
  await page.waitForTimeout(400)
})
await shot(page, 'offline-ansicht', async () => {
  await open(page, '/offline', 2500)
  await page.click('.note-card >> nth=0')
  await page.waitForTimeout(1500)
})

page = await signIn({ theme: 'dark' })
await shot(page, 'dunkel', () => open(page, relaunch, 2500))

page = await signIn()
await shot(page, 'anmelden', async () => {
  await page.context().clearCookies()
  await open(page, '/anmelden', 800)
})

/* ---------- Phone ---------- */

page = await signIn({ width: 390, height: 844, phone: true })
await shot(page, 'handy-liste', async () => {})
await shot(
  page,
  'handy-drawer',
  async () => {
    await page.tap('button[aria-label="Ordner öffnen"]')
    await page.waitForTimeout(700)
  },
  async () => {
    await page.tap('.row:has-text("Alle Notizen")')
    await page.waitForTimeout(1200)
  },
)
await shot(page, 'handy-notiz', async () => {
  await page.tap('.note-card:has-text("Lissabon – Packliste")')
  await page.waitForTimeout(2200)
})
await shot(
  page,
  'handy-menue',
  async () => {
    await page.tap('button[aria-label="Weitere Optionen"]')
    await page.waitForTimeout(700)
  },
  async () => {
    await page.keyboard.press('Escape')
    await page.waitForTimeout(400)
  },
)
await shot(page, 'handy-plus', async () => {
  await page.tap('.editor .back-button')
  await page.waitForTimeout(900)
  await page.tap('.plus-fab')
  await page.waitForTimeout(700)
})

/* ---------- Last: writes into a fresh note ---------- */

page = await signIn()
await shot(
  page,
  'slash',
  async () => {
    await open(page, '/')
    await page.click('.create-button')
    await page.click(`${menuItem('Notiz')} >> nth=0`)
    await page.waitForTimeout(1800)
    await page.click('.ProseMirror')
    await page.keyboard.type('/')
    await page.waitForTimeout(700)
  },
  escape(page),
)

await browser.close()
console.log(`${written} images written to ${outDir}`)
if (problems.length > 0) {
  console.error(problems.join('\n'))
  process.exit(1)
}
