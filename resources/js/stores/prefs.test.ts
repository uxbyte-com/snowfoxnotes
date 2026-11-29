// @vitest-environment happy-dom
import { describe, expect, it, vi } from 'vitest'

// The store module creates a reactive object on import; Alpine is not needed for the pure part.
vi.mock('../livewire', () => ({ Alpine: { reactive: <T>(value: T) => value } }))

const {
  sanitizePrefs,
  withAccountPrefs,
  accountPrefsOf,
  hasOwnChoices,
  sidebarHiddenOf,
  withSidebarRow,
  ACCOUNT_KEYS,
} = await import('./prefs')

describe('sanitizePrefs', () => {
  it('fills in defaults for an empty store', () => {
    const prefs = sanitizePrefs(null, null)
    expect(prefs.theme).toBe('system')
    expect(prefs.fontSize).toBe('medium')
  })

  it('takes the legacy theme only when nothing else is stored', () => {
    expect(sanitizePrefs(null, 'dark').theme).toBe('dark')
    expect(sanitizePrefs({ theme: 'light' }, 'dark').theme).toBe('light')
  })

  it('repairs unknown values', () => {
    const prefs = sanitizePrefs(
      { fontSize: 'huge' as never, lineWidth: 'endless' as never, theme: 'neon' as never },
      null,
    )
    expect(prefs.fontSize).toBe('medium')
    expect(prefs.lineWidth).toBe('medium')
    expect(prefs.theme).toBe('system')
  })

  it('starts with the system font and no accessibility overrides', () => {
    const prefs = sanitizePrefs(null, null)
    expect(prefs.typeface).toBe('system')
    expect(prefs.leading).toBe('normal')
    expect(prefs.contrast).toBe('system')
    expect(prefs.motion).toBe('system')
    expect(prefs.underlineLinks).toBe(false)
  })

  it('keeps reading choices and repairs unknown ones', () => {
    const kept = sanitizePrefs(
      {
        typeface: 'opendyslexic',
        fontSize: 'xlarge',
        leading: 'loose',
        contrast: 'more',
        motion: 'reduce',
        underlineLinks: true,
      },
      null,
    )
    expect(kept).toMatchObject({
      typeface: 'opendyslexic',
      fontSize: 'xlarge',
      leading: 'loose',
      contrast: 'more',
      motion: 'reduce',
      underlineLinks: true,
    })

    const repaired = sanitizePrefs(
      { typeface: 'comic-sans' as never, leading: 'double' as never, underlineLinks: 'yes' as never },
      null,
    )
    expect(repaired).toMatchObject({ typeface: 'system', leading: 'normal', underlineLinks: false })
  })

  it('replaces the former default app name but keeps a chosen one', () => {
    expect(sanitizePrefs({ appName: 'Bluebird Notes' }, null).appName).toBe('Snowfox Notes')
    expect(sanitizePrefs({ appName: 'Meine Notizen' }, null).appName).toBe('Meine Notizen')
  })

  it('takes a former icon colour as accent unless an accent was chosen', () => {
    expect(sanitizePrefs({ accent: 'blue', appIcon: 'purple' }, null).accent).toBe('purple')
    expect(sanitizePrefs({ appIcon: 'green' }, null).accent).toBe('green')
    expect(sanitizePrefs({ accent: 'orange', appIcon: 'purple' }, null).accent).toBe('orange')
    expect(sanitizePrefs({ accent: 'blue', appIcon: 'bogus' }, null).accent).toBe('blue')
    expect(sanitizePrefs({ accent: 'blue', appIcon: 'purple' }, null)).not.toHaveProperty('appIcon')
  })

  it('brings the assistant in by swipe on phones unless the device asks for the button', () => {
    expect(sanitizePrefs(null, null).assistantAccess).toBe('swipe')
    expect(sanitizePrefs({ assistantAccess: 'button' }, null).assistantAccess).toBe('button')
    expect(sanitizePrefs({ assistantAccess: 'always' as never }, null).assistantAccess).toBe('swipe')
  })
})

describe('account preferences', () => {
  it('lets the account win over the device, but keeps what belongs to the screen', () => {
    const device = sanitizePrefs({ theme: 'light', fontSize: 'xlarge', accent: 'blue', pdfNotes: false }, null)
    const merged = withAccountPrefs(device, { theme: 'dark', accent: 'green', typeface: 'literata' })

    expect(merged).toMatchObject({
      theme: 'dark',
      accent: 'green',
      typeface: 'literata',
      fontSize: 'xlarge',
      pdfNotes: false,
    })
  })

  it('repairs what the server sends and leaves the device alone on pages for guests', () => {
    const device = sanitizePrefs({ theme: 'light' }, null)

    expect(withAccountPrefs(device, null)).toBe(device)
    expect(withAccountPrefs(device, { theme: 'neon' as never, startView: '../etc' }).theme).toBe('system')
    expect(withAccountPrefs(device, { startView: 'folder:fd_abc123' }).startView).toBe('folder:fd_abc123')
    expect(withAccountPrefs(device, { startView: 'folder:' }).startView).toBe('all')
  })

  it('sends only what belongs to the account – defaults as null, so they follow the instance', () => {
    const account = accountPrefsOf(sanitizePrefs({ fontSize: 'large', appName: 'Meins', theme: 'dark' }, null))

    expect(Object.keys(account).sort()).toEqual([...ACCOUNT_KEYS, 'synced'].sort())
    expect(account).not.toHaveProperty('fontSize')
    expect(account).not.toHaveProperty('appName')
    expect(account).toMatchObject({ theme: 'dark', accent: null, typeface: null, synced: true })
  })

  it('takes the default for a key a synced account no longer has – not what the device chose before', () => {
    const device = sanitizePrefs({ theme: 'dark', accent: 'teal', fontSize: 'large' }, null)

    expect(withAccountPrefs(device, { synced: true })).toMatchObject({
      theme: 'system',
      accent: 'blue',
      fontSize: 'large',
    })
    // Not synced yet: the device keeps what the account does not say.
    expect(withAccountPrefs(device, { typeface: 'lexend' })).toMatchObject({
      theme: 'dark',
      accent: 'teal',
      typeface: 'lexend',
    })
  })

  it('knows whether a device holds choices the account has not seen yet', () => {
    expect(hasOwnChoices(sanitizePrefs(null, null))).toBe(false)
    // Text size is the device's own – no reason to hand it to the account.
    expect(hasOwnChoices(sanitizePrefs({ fontSize: 'large' }, null))).toBe(false)
    expect(hasOwnChoices(sanitizePrefs({ accent: 'teal' }, null))).toBe(true)
  })

  it('starts with previews, spell check and the top level for new notes', () => {
    expect(sanitizePrefs(null, null)).toMatchObject({
      startView: 'all',
      defaultFolder: null,
      listPreview: true,
      spellcheck: true,
    })
    expect(sanitizePrefs({ listPreview: 'nein' as never, defaultFolder: 42 as never }, null)).toMatchObject({
      listPreview: true,
      defaultFolder: null,
    })
  })

  it('keeps only known sidebar rows, each once and in their own order', () => {
    expect(sanitizePrefs(null, null).sidebarHidden).toBe('')
    expect(sidebarHiddenOf('templates trash  calendar templates')).toBe('calendar templates')
    expect(sidebarHiddenOf(['calendar'])).toBe('')
    expect(withSidebarRow('', 'media', false)).toBe('media')
    expect(withSidebarRow('media', 'calendar', false)).toBe('calendar media')
    expect(withSidebarRow('calendar media', 'media', true)).toBe('calendar')
    // A hidden row and nothing else: the default again, so the account stores nothing.
    expect(
      accountPrefsOf(sanitizePrefs({ sidebarHidden: withSidebarRow('media', 'media', true) }, null)).sidebarHidden,
    ).toBeNull()
  })
})
