/**
 * The tour on first start – once per device, because the gestures depend on
 * the device: phones swipe and long-press, computers click.
 */
import { t } from '../lib/i18n'
import { isCompact } from '../lib/viewport'
import { drawing as svg, openStepDialog, type Step } from './step-dialog'

const STRUCTURE = svg(`
  <rect x="4" y="4" width="72" height="102" rx="8" class="tour__surface"/>
  <rect x="84" y="4" width="112" height="102" rx="8" class="tour__surface"/>
  <rect x="12" y="14" width="56" height="10" rx="5" class="tour__accent"/>
  <rect x="12" y="30" width="44" height="7" rx="3.5" class="tour__line"/>
  <rect x="20" y="43" width="40" height="7" rx="3.5" class="tour__line"/>
  <rect x="20" y="56" width="34" height="7" rx="3.5" class="tour__line"/>
  <rect x="12" y="72" width="30" height="7" rx="3.5" class="tour__line"/>
  <rect x="94" y="14" width="70" height="8" rx="4" class="tour__line tour__line--strong"/>
  <rect x="94" y="28" width="92" height="6" rx="3" class="tour__line"/>
  <rect x="94" y="50" width="60" height="8" rx="4" class="tour__line tour__line--strong"/>
  <rect x="94" y="64" width="86" height="6" rx="3" class="tour__line"/>
  <rect x="94" y="86" width="48" height="6" rx="3" class="tour__line"/>`)

/** With the words of the page language – built when the tour opens. */
const edges = (): string =>
  svg(`
  <rect x="58" y="4" width="84" height="102" rx="12" class="tour__surface"/>
  <rect x="68" y="16" width="44" height="7" rx="3.5" class="tour__line tour__line--strong"/>
  <rect x="68" y="32" width="64" height="6" rx="3" class="tour__line"/>
  <rect x="68" y="46" width="52" height="6" rx="3" class="tour__line"/>
  <path d="M14 55h30" class="tour__arrow"/><path d="M36 47l9 8-9 8" class="tour__arrow"/>
  <path d="M186 75h-30" class="tour__arrow tour__arrow--secondary"/><path d="M164 67l-9 8 9 8" class="tour__arrow tour__arrow--secondary"/>
  <text x="14" y="42" class="tour__text">${t('Ordner')}</text>
  <text x="118" y="102" class="tour__text tour__text--secondary">${t('AI-Assistant')}</text>`)

const ROWS = svg(`
  <rect x="4" y="10" width="192" height="30" rx="8" class="tour__surface--filled"/>
  <rect x="16" y="19" width="52" height="6" rx="3" class="tour__line tour__line--strong"/>
  <rect x="16" y="29" width="80" height="5" rx="2.5" class="tour__line"/>
  <circle cx="46" cy="25" r="13" class="tour__accent-ring"/><circle cx="46" cy="25" r="6" class="tour__accent"/>
  <rect x="52" y="46" width="120" height="58" rx="10" class="tour__menu"/>
  <rect x="64" y="58" width="56" height="6" rx="3" class="tour__line"/>
  <rect x="64" y="72" width="72" height="6" rx="3" class="tour__line"/>
  <rect x="64" y="86" width="46" height="6" rx="3" class="tour__line"/>`)

const MOUSE = svg(`
  <rect x="4" y="4" width="192" height="102" rx="8" class="tour__surface"/>
  <rect x="14" y="16" width="60" height="7" rx="3.5" class="tour__line tour__line--strong"/>
  <rect x="14" y="30" width="84" height="6" rx="3" class="tour__line"/>
  <rect x="96" y="44" width="90" height="52" rx="8" class="tour__menu"/>
  <rect x="106" y="56" width="52" height="6" rx="3" class="tour__line"/>
  <rect x="106" y="70" width="64" height="6" rx="3" class="tour__line"/>
  <rect x="106" y="84" width="44" height="6" rx="3" class="tour__line"/>
  <circle cx="92" cy="44" r="5" class="tour__accent"/>`)

const WRITE = svg(`
  <rect x="4" y="4" width="192" height="102" rx="8" class="tour__surface"/>
  <rect x="16" y="16" width="80" height="9" rx="4.5" class="tour__line tour__line--strong"/>
  <rect x="16" y="34" width="120" height="6" rx="3" class="tour__line"/>
  <rect x="16" y="48" width="20" height="14" rx="4" class="tour__accent"/>
  <text x="21" y="59" class="tour__text tour__text--on-accent">/</text>
  <rect x="44" y="48" width="96" height="14" rx="4" class="tour__menu"/>
  <rect x="16" y="72" width="72" height="26" rx="6" class="tour__thumbnail"/>
  <path d="M22 92l14-12 10 9 8-7 12 10" class="tour__arrow tour__arrow--thin"/>`)

const OFFLINE = svg(`
  <rect x="4" y="4" width="192" height="102" rx="8" class="tour__surface"/>
  <rect x="16" y="16" width="70" height="8" rx="4" class="tour__line tour__line--strong"/>
  <rect x="16" y="30" width="110" height="6" rx="3" class="tour__line"/>
  <rect x="16" y="52" width="60" height="8" rx="4" class="tour__line tour__line--strong"/>
  <rect x="16" y="66" width="96" height="6" rx="3" class="tour__line"/>
  <circle cx="160" cy="58" r="22" class="tour__accent-ring"/>
  <path d="M150 58l7 7 13-14" class="tour__arrow"/>`)

function tourSteps(): Step[] {
  return [
    {
      title: t('Ordner, Labels, Papierkorb'),
      text: t(
        'Notizen liegen in beliebig tief verschachtelten Ordnern. Labels kommen quer dazu, Gelöschtes wartet erst im Papierkorb. Alle Konten dieser Instanz sehen denselben Bestand.',
      ),
      image: STRUCTURE,
    },
    ...(isCompact() ? touchSteps() : pointerSteps()),
    {
      title: t('Auch ohne Verbindung'),
      text: t(
        'Maßgeblich ist dein Server. Was du unterwegs brauchst, machst du über das Menü einer Notiz oder eines Ordners „Offline verfügbar“ – ohne Netz öffnet sich dann eine Ansicht, in der du genau das lesen und bearbeiten kannst.',
      ),
      image: OFFLINE,
    },
    {
      title: t('Schreib einfach los'),
      text: t(
        'Ein „/“ im Text öffnet die Blockarten – Überschrift, Liste, Aufgabe, Tabelle, Diagramm. Mit „@“ rufst du jemanden in die Notiz.',
      ),
      image: WRITE,
    },
  ]
}

function touchSteps(): Step[] {
  return [
    {
      title: t('Wischen statt suchen'),
      text: t(
        'Vom linken Rand wischen holt die Ordner, vom rechten den AI-Assistant. Aus einer Notiz führt dieselbe Geste zurück.',
      ),
      image: edges(),
    },
    {
      title: t('Lang auf eine Notiz tippen'),
      text: t(
        'Das öffnet ihr Menü – anheften, verschieben, offline verfügbar machen, in den Papierkorb. Es ist der Rechtsklick fürs Handy.',
      ),
      image: ROWS,
    },
  ]
}

function pointerSteps(): Step[] {
  return [
    {
      title: t('Mit Maus und Tastatur'),
      text: t(
        'Rechtsklick öffnet überall das passende Menü – auch auf der freien Fläche der Notizspalte. Ordner und Notizen lassen sich ziehen, ⌘N legt eine neue Notiz an, ⌘/ zeigt alle Kürzel.',
      ),
      image: MOUSE,
    },
  ]
}

export function openTour(onDone: () => void): void {
  openStepDialog(tourSteps(), { finish: t('Los geht’s'), onDone })
}
