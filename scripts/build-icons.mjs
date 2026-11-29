#!/usr/bin/env node
/**
 * Builds every app icon in public/ from one drawing: the curled-up snow fox,
 * in each colour of resources/data/app-icons.json.
 *
 *   favicon-<id>.svg              rounded square – favicon, brand mark, source of the PNGs
 *   icon-192-<id>.png, icon-512-<id>.png   the same as PNG (web manifest)
 *   icon-maskable-512-<id>.png    full bleed, fox inside the safe zone (Android)
 *   apple-touch-icon-<id>.png     full bleed, 180 px – iOS rounds it itself
 *
 * The files without a colour (favicon.svg, icon-192.png, …) are the blue ones;
 * favicon.ico carries 16, 32 and 48 px.
 *
 * Each colour gets a stamp of its drawing (`v` in app-icons.json). Every
 * address of an icon carries it, so browsers fetch a changed icon anew
 * instead of showing the old one from their cache.
 *
 * Needs rsvg-convert (librsvg) and ImageMagick: npm run icons
 */
import { execFileSync } from 'node:child_process'
import { createHash } from 'node:crypto'
import { copyFileSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..')
const PUBLIC = join(ROOT, 'public')
const LIST = join(ROOT, 'resources/data/app-icons.json')
const COLORS = JSON.parse(readFileSync(LIST, 'utf8'))
const DEFAULT = 'blue'

/**
 * rounded: the favicon; bleed: no corners, the platform shapes it;
 * maskable: bleed with a smaller fox, inside Android's safe circle.
 *
 * The fox is white. Two masks cut the background colour back in: the line
 * between body and tail plus the gap around the head, and the closed eye.
 */
function svg({ from, to }, shape) {
  const corner = shape === 'rounded' ? ' rx="114"' : ''
  // The fox spans about 72–448 × 62–436; its centre goes into the middle of the safe zone.
  const transform = shape === 'maskable' ? ' transform="translate(256 256) scale(0.78) translate(-260 -249)"' : ''
  const head =
    'M246 226C246 202 252 186 260 174L236 86L300 128L334 70L360 166L428 244L354 278L288 276C264 270 246 250 246 226Z'
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="${from}"/>
      <stop offset="1" stop-color="${to}"/>
    </linearGradient>
    <mask id="body">
      <rect x="-64" y="-64" width="640" height="640" fill="#fff"/>
      <path d="M137 194A118 118 0 1 0 345 222" fill="none" stroke="#000" stroke-width="14" stroke-linecap="round"/>
      <path d="${head}" stroke="#000" stroke-width="44" stroke-linejoin="round"/>
    </mask>
    <mask id="eye">
      <rect x="-64" y="-64" width="640" height="640" fill="#fff"/>
      <path d="M322 189q15 13 30 0" fill="none" stroke="#000" stroke-width="12" stroke-linecap="round"/>
    </mask>
  </defs>
  <rect width="512" height="512"${corner} fill="url(#g)"/>
  <g fill="#fff"${transform}>
    <g mask="url(#body)">
      <circle cx="220" cy="288" r="148"/>
      <path d="M282 422C360 390 424 344 440 252L358 288L314 288Z"/>
    </g>
    <path d="${head}" stroke="#fff" stroke-width="16" stroke-linejoin="round" mask="url(#eye)"/>
  </g>
</svg>
`
}

function png(source, size, file, work) {
  const input = join(work, 'icon.svg')
  writeFileSync(input, source)
  execFileSync('rsvg-convert', ['-w', String(size), '-h', String(size), input, '-o', join(PUBLIC, file)])
}

const work = mkdtempSync(join(tmpdir(), 'icons-'))
try {
  for (const color of COLORS) {
    const rounded = svg(color, 'rounded')
    color.v = createHash('sha256')
      .update(['rounded', 'bleed', 'maskable'].map((shape) => svg(color, shape)).join(''))
      .digest('hex')
      .slice(0, 10)
    writeFileSync(join(PUBLIC, `favicon-${color.id}.svg`), rounded)
    png(rounded, 192, `icon-192-${color.id}.png`, work)
    png(rounded, 512, `icon-512-${color.id}.png`, work)
    png(svg(color, 'maskable'), 512, `icon-maskable-512-${color.id}.png`, work)
    png(svg(color, 'bleed'), 180, `apple-touch-icon-${color.id}.png`, work)
  }

  for (const name of ['favicon.svg', 'icon-192.png', 'icon-512.png', 'icon-maskable-512.png', 'apple-touch-icon.png']) {
    const [base, extension] = [name.slice(0, name.lastIndexOf('.')), name.slice(name.lastIndexOf('.'))]
    copyFileSync(join(PUBLIC, `${base}-${DEFAULT}${extension}`), join(PUBLIC, name))
  }

  const sizes = [16, 32, 48].map((size) => {
    const file = join(work, `ico-${size}.png`)
    execFileSync('rsvg-convert', ['-w', String(size), '-h', String(size), join(PUBLIC, 'favicon.svg'), '-o', file])
    return file
  })
  execFileSync('magick', [...sizes, join(PUBLIC, 'favicon.ico')])
} finally {
  rmSync(work, { recursive: true, force: true })
}

// One colour per line, as the list was written by hand.
const entry = ({ id, label, from, to, v }) =>
  `  { "id": ${JSON.stringify(id)}, "label": ${JSON.stringify(label)}, "from": "${from}", "to": "${to}", "v": "${v}" }`
writeFileSync(LIST, `[\n${COLORS.map(entry).join(',\n')}\n]\n`)

console.log(`✓ Icons for ${COLORS.map((color) => color.id).join(', ')}`)
