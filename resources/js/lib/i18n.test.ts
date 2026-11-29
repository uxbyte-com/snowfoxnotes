// @vitest-environment happy-dom
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'
import EN from '../lang/en.json'
import { count, language, t } from './i18n'

const DICTIONARY: Record<string, string> = EN
const ROOT = join(__dirname, '..')

/** Every non-test TypeScript file of the browser code. */
function sources(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) return sources(path)
    return name.endsWith('.ts') && !name.endsWith('.test.ts') && !name.endsWith('.d.ts') ? [path] : []
  })
}

/** The texts passed as literals to t() and count(): `t('…')`, and `count(n, 'A', 'B')` as the one pair key `A|B`. */
function keysIn(code: string): string[] {
  const literal = String.raw`'((?:[^'\\]|\\.)*)'`
  const keys: string[] = []
  for (const match of code.matchAll(new RegExp(String.raw`\bt\(\s*${literal}`, 'g'))) keys.push(match[1]!)
  for (const match of code.matchAll(new RegExp(String.raw`\bcount\([^,()]+,\s*${literal}\s*,\s*${literal}`, 'g'))) {
    keys.push(`${match[1]!}|${match[2]!}`)
  }
  return keys.map((key) => key.replace(/\\(.)/g, '$1'))
}

const placeholders = (text: string) => [...text.matchAll(/:([a-zA-Z]\w*)/g)].map((m) => m[1]).sort()

const used = new Set(sources(ROOT).flatMap((file) => keysIn(readFileSync(file, 'utf8'))))

describe('i18n', () => {
  afterEach(() => {
    document.documentElement.lang = ''
  })

  it('has an English text for every text the browser code shows', () => {
    expect([...used].filter((key) => !(key in DICTIONARY))).toEqual([])
  })

  it('keeps the placeholders of every text', () => {
    const broken = Object.entries(DICTIONARY).filter(([de, en]) => placeholders(de).join() !== placeholders(en).join())
    expect(broken).toEqual([])
  })

  it('carries no translations nobody uses any more', () => {
    expect(Object.keys(DICTIONARY).filter((key) => !used.has(key))).toEqual([])
  })

  it('speaks German unless the page says English – and fills in placeholders', () => {
    expect(language()).toBe('de')
    expect(t('Gelöscht: :name', { name: 'Plan' })).toBe('Gelöscht: Plan')
    document.documentElement.lang = 'en'
    expect(language()).toBe('en')
    expect(t('Noch nicht übersetzt')).toBe('Noch nicht übersetzt')
  })

  it('tells one German word for two things apart by its context – German shows the word alone', () => {
    expect(t('Sichern [Export]')).toBe('Sichern')
    document.documentElement.lang = 'en'
    expect(t('Sichern [Export]')).toBe('Export')
    expect(t('Sichern')).toBe('Save')
  })

  it('counts in the digits of the language', () => {
    document.documentElement.lang = 'de'
    expect(count(1240, 'Notiz', 'Notizen')).toBe('1.240 Notizen')
    expect(count(1, 'Notiz', 'Notizen')).toBe('1 Notiz')
  })

  it('translates a counted noun as one pair – apart from the word on its own – and fills :count in sentences', () => {
    document.documentElement.lang = 'en'
    expect(count(1, 'Notiz', 'Notizen')).toBe('1 note')
    expect(count(1240, 'Notiz', 'Notizen')).toBe('1,240 notes')
    expect(t('Notiz')).toBe('Note')
    expect(count(2, ':count Notiz bereit', ':count Notizen bereit')).toBe('2 notes ready')
    document.documentElement.lang = 'de'
    expect(count(1, ':count Notiz bereit', ':count Notizen bereit')).toBe('1 Notiz bereit')
  })
})
