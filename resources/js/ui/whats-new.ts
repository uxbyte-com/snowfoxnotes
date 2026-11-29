/**
 * What is new after an update – shown once per account (`newsSeen`, it
 * follows the person to every device), the first time the workspace opens
 * with a release the account has not seen yet. A new account gets the tour
 * instead and counts as having seen everything up to now.
 *
 * Writing the news of a release: put it on top of RELEASES with an id larger
 * than the one before (the date of the release works) and a few steps – what
 * it is, in one or two sentences, and where to find it.
 */
import { t } from '../lib/i18n'
import { drawing, openStepDialog, type Step } from './step-dialog'

interface Release {
  /** Sorts by text: a newer release has a larger id. */
  id: string
  steps: (show: (view: string) => void) => Step[]
}

const CALENDAR = drawing(`
  <rect x="4" y="4" width="112" height="102" rx="8" class="tour__surface"/>
  <rect x="14" y="14" width="56" height="8" rx="4" class="tour__line tour__line--strong"/>
  ${[0, 1, 2, 3]
    .map((row) =>
      [0, 1, 2, 3, 4, 5, 6]
        .map((col) => {
          const x = 14 + col * 14
          const y = 32 + row * 18
          const chosen = row === 1 && col === 2
          return `<rect x="${x}" y="${y}" width="10" height="10" rx="5" class="${chosen ? 'tour__accent' : 'tour__line'}"/>`
        })
        .join(''),
    )
    .join('')}
  <rect x="124" y="4" width="72" height="102" rx="8" class="tour__surface--filled"/>
  <rect x="132" y="14" width="40" height="6" rx="3" class="tour__line tour__line--strong"/>
  <rect x="132" y="28" width="8" height="8" rx="2" class="tour__accent"/>
  <rect x="144" y="29" width="44" height="6" rx="3" class="tour__line"/>
  <rect x="132" y="44" width="8" height="8" rx="2" class="tour__line"/>
  <rect x="144" y="45" width="36" height="6" rx="3" class="tour__line"/>
  <rect x="132" y="64" width="40" height="6" rx="3" class="tour__line tour__line--strong"/>
  <rect x="132" y="78" width="56" height="6" rx="3" class="tour__line"/>
  <rect x="132" y="90" width="44" height="6" rx="3" class="tour__line"/>`)

const GALLERY = drawing(`
  ${[0, 1, 2]
    .map((col) => {
      const x = 8 + col * 64
      return `<rect x="${x}" y="8" width="56" height="64" rx="8" class="tour__surface"/>
        <rect x="${x + 6}" y="16" width="44" height="56" rx="4" class="tour__surface--filled"/>
        <rect x="${x + 12}" y="24" width="26" height="5" rx="2.5" class="tour__line tour__line--strong"/>
        <rect x="${x + 12}" y="35" width="32" height="4" rx="2" class="tour__line"/>
        <rect x="${x + 12}" y="44" width="24" height="4" rx="2" class="tour__line"/>
        <rect x="${x}" y="80" width="40" height="6" rx="3" class="tour__line tour__line--strong"/>
        <rect x="${x}" y="92" width="52" height="5" rx="2.5" class="tour__line"/>`
    })
    .join('')}
  <rect x="146" y="12" width="22" height="11" rx="5.5" class="tour__accent"/>`)

const SIDEBAR = drawing(`
  <rect x="4" y="4" width="192" height="102" rx="8" class="tour__surface"/>
  ${[0, 1, 2, 3]
    .map((row) => {
      const y = 16 + row * 22
      const on = row !== 2
      return `<rect x="16" y="${y + 2}" width="${[52, 70, 44, 60][row]}" height="7" rx="3.5" class="tour__line tour__line--strong"/>
        <rect x="150" y="${y}" width="30" height="12" rx="6" class="${on ? 'tour__accent' : 'tour__menu'}"/>
        <circle cx="${on ? 174 : 156}" cy="${y + 6}" r="4.5" class="tour__surface--filled"/>`
    })
    .join('')}`)

const MOVE = drawing(`
  <rect x="4" y="18" width="52" height="30" rx="6" class="tour__surface"/>
  <rect x="4" y="62" width="52" height="30" rx="6" class="tour__surface"/>
  <rect x="12" y="29" width="36" height="7" rx="3.5" class="tour__line"/>
  <rect x="12" y="73" width="30" height="7" rx="3.5" class="tour__line"/>
  <path d="M64 33h40M64 77h40" class="tour__arrow tour__arrow--thin"/>
  <path d="M96 25l9 8-9 8M96 69l9 8-9 8" class="tour__arrow tour__arrow--thin"/>
  <rect x="114" y="8" width="82" height="94" rx="10" class="tour__surface--filled"/>
  <rect x="126" y="22" width="44" height="8" rx="4" class="tour__accent"/>
  <rect x="126" y="40" width="58" height="6" rx="3" class="tour__line"/>
  <rect x="126" y="54" width="48" height="6" rx="3" class="tour__line"/>
  <rect x="126" y="68" width="54" height="6" rx="3" class="tour__line"/>`)

const REMINDER = drawing(`
  <rect x="50" y="6" width="100" height="98" rx="14" class="tour__surface"/>
  <rect x="60" y="24" width="80" height="34" rx="9" class="tour__surface--filled"/>
  <circle cx="74" cy="41" r="7" class="tour__accent"/>
  <rect x="86" y="33" width="44" height="6" rx="3" class="tour__line tour__line--strong"/>
  <rect x="86" y="44" width="32" height="5" rx="2.5" class="tour__line"/>
  <rect x="60" y="66" width="80" height="26" rx="9" class="tour__menu"/>
  <rect x="70" y="76" width="50" height="6" rx="3" class="tour__line"/>`)

const BACKUP = drawing(`
  <rect x="20" y="20" width="70" height="70" rx="10" class="tour__surface"/>
  <rect x="32" y="34" width="46" height="8" rx="4" class="tour__line tour__line--strong"/>
  <rect x="32" y="50" width="38" height="6" rx="3" class="tour__line"/>
  <rect x="32" y="64" width="42" height="6" rx="3" class="tour__line"/>
  <path d="M100 55h28" class="tour__arrow"/><path d="M120 47l9 8-9 8" class="tour__arrow"/>
  <rect x="140" y="30" width="44" height="50" rx="10" class="tour__surface--filled"/>
  <path d="M152 55l7 7 13-14" class="tour__arrow"/>`)

const REVEAL = drawing(`
  ${[0, 1, 2]
    .map((row) => {
      const y = 8 + row * 34
      const open = row === 0
      return `<rect x="20" y="${y}" width="160" height="${open ? 30 : 26}" rx="7" class="tour__surface"/>
        <path d="${open ? `M31 ${y + 11}l4 4 4-4` : `M33 ${y + 9}l4 4-4 4`}" class="tour__arrow tour__arrow--thin"/>
        <rect x="48" y="${y + 9}" width="${[84, 70, 92][row]}" height="7" rx="3.5" class="tour__line tour__line--strong"/>
        ${open ? `<rect x="48" y="${y + 20}" width="60" height="5" rx="2.5" class="tour__accent"/>` : ''}`
    })
    .join('')}`)

const ASK = drawing(`
  <rect x="16" y="12" width="112" height="30" rx="12" class="tour__surface"/>
  <rect x="28" y="23" width="78" height="7" rx="3.5" class="tour__line tour__line--strong"/>
  <rect x="72" y="52" width="112" height="46" rx="12" class="tour__surface--filled"/>
  <rect x="84" y="63" width="22" height="22" rx="5" class="tour__accent"/>
  <rect x="114" y="65" width="56" height="6" rx="3" class="tour__line tour__line--strong"/>
  <rect x="114" y="77" width="40" height="5" rx="2.5" class="tour__line"/>`)

const READING = drawing(`
  <rect x="40" y="6" width="74" height="98" rx="6" class="tour__surface"/>
  ${[0, 1, 2, 3, 4]
    .map(
      (row) =>
        `<rect x="50" y="${20 + row * 15}" width="${[54, 46, 52, 38, 48][row]}" height="6" rx="3" class="tour__line"/>`,
    )
    .join('')}
  <circle cx="126" cy="64" r="24" class="tour__surface--filled"/>
  <rect x="112" y="60" width="28" height="8" rx="4" class="tour__accent"/>
  <path d="M143 81l17 17" class="tour__arrow"/>`)

const TOOLBAR = drawing(`
  <rect x="10" y="16" width="180" height="26" rx="7" class="tour__surface"/>
  <rect x="20" y="26" width="38" height="6" rx="3" class="tour__line tour__line--strong"/>
  ${[0, 1, 2, 3]
    .map((tool) => `<rect x="${72 + tool * 16}" y="24" width="10" height="10" rx="3" class="tour__line"/>`)
    .join('')}
  <rect x="146" y="24" width="34" height="10" rx="5" class="tour__accent"/>
  <rect x="116" y="50" width="74" height="54" rx="7" class="tour__surface--filled"/>
  ${[0, 1, 2]
    .map(
      (row) => `<rect x="126" y="${60 + row * 14}" width="${[48, 38, 44][row]}" height="6" rx="3" class="tour__line"/>`,
    )
    .join('')}`)

const BLOCK_MENU = drawing(`
  <rect x="10" y="30" width="6" height="6" rx="3" class="tour__accent"/>
  <rect x="24" y="30" width="74" height="6" rx="3" class="tour__line tour__line--strong"/>
  <rect x="24" y="46" width="60" height="6" rx="3" class="tour__line"/>
  <rect x="24" y="62" width="68" height="6" rx="3" class="tour__line"/>
  <rect x="112" y="12" width="78" height="86" rx="7" class="tour__surface--filled"/>
  ${[0, 1, 2]
    .map(
      (row) => `<rect x="122" y="${24 + row * 14}" width="${[50, 40, 46][row]}" height="6" rx="3" class="tour__line"/>`,
    )
    .join('')}
  <rect x="122" y="70" width="44" height="6" rx="3" class="tour__accent"/>
  <rect x="122" y="84" width="34" height="6" rx="3" class="tour__line"/>`)

/** Newest first. */
const RELEASES: Release[] = [
  {
    id: '2026-11-08.1',
    steps: () => [
      {
        title: t('Der AI-Assistant'),
        text: t(
          'Ein Chat, der deine Notizen kennt: Er sucht, fasst zusammen, formuliert um und schlägt Änderungen vor, die erst mit deinem Okay passieren. Antworten kommen von OpenAI, Mistral oder einem eigenen Server wie Ollama. Er bleibt aus, bis ein Admin unter Einstellungen → AI-Assistant einen Dienst wählt – wer bisher DeepSeek hatte, wählt dort einen neuen. Was er in eine Notiz schreibt, bleibt als KI-Text gekennzeichnet.',
        ),
        image: ASK,
      },
    ],
  },
  {
    id: '2026-11-07.2',
    steps: () => [
      {
        title: t('Aufgeräumte Menüs im Editor'),
        text: t(
          'Das + neben einem Block fügt jetzt nur noch hinzu und bietet alles, was auch „/“ bietet. Der Griff daneben ändert den Block selbst und kann ihn neu auch duplizieren oder löschen. Widerrufen findest du oben in der Symbolleiste.',
        ),
        image: BLOCK_MENU,
      },
    ],
  },
  {
    id: '2026-11-07.1',
    steps: () => [
      {
        title: t('Eine ruhigere Symbolleiste'),
        text: t(
          'Die Leiste über dem Text zeigt jetzt nur noch das Häufigste. Blockart und „Einfügen“ haben eigene Menüs.',
        ),
        image: TOOLBAR,
      },
    ],
  },
  {
    id: '2026-11-06.1',
    steps: () => [
      {
        title: t('Texte aus PDFs, ohne Umweg'),
        text: t(
          'Die Suche kennt jetzt den Inhalt deiner PDFs, ganz ohne Schlüssel: Dein Browser liest ihren Text selbst, und an einem Computer auch Scans. Dabei verlässt nichts deine Instanz. Mistral gibt es weiter als Wahl für Scans.',
        ),
        image: READING,
      },
    ],
  },
  {
    id: '2026-11-04.2',
    steps: (show) => [
      {
        title: t('Zum Aufdecken'),
        text: t(
          'Ein neuer Block für Karteikarten: oben die Frage, darunter verdeckt die Antwort – ein Tipp auf den Pfeil deckt sie auf. Beim nächsten Öffnen ist wieder alles zu. Einfügen über „/“ oder die Symbolleiste.',
        ),
        image: REVEAL,
      },
      {
        title: t('Vorlagen, neu gemacht'),
        text: t(
          'Über zwanzig Vorlagen, gründlich überarbeitet – mit Tabellen, Aufgaben samt Termin im Kalender und Karteikarten. Neu dabei: Lernen mit Karteikarten, Vokabeln und Prüfungsvorbereitung, dazu Tagesplanung, Entscheidung, Umzug, Haushaltsbuch und mehr. Hast du eine schon hinzugefügt, zeigt die Galerie „Neue Fassung“.',
        ),
        image: GALLERY,
        action: { label: t('Vorlagen ansehen'), run: () => show('templates') },
      },
      {
        title: t('Deine KI kennt mehr'),
        text: t(
          'Jede KI, die du über MCP verbindest, legt jetzt Notizen aus deinen Vorlagen an, sieht deinen Posteingang und fragt dich mit Karteikarten ab: „Leg das Protokoll für heute an“, „Frag mich Lektion 4 ab“.',
        ),
        image: ASK,
      },
    ],
  },
  {
    id: '2026-11-04',
    steps: (show) => [
      {
        title: t('Der Kalender'),
        text: t(
          'Gib einer Notiz ein Datum – unter dem Titel – oder einer Aufgabe einen Tag: über das Kalender-Symbol in der Werkzeugleiste oder ein „>“ in der Zeile. Der Kalender zeigt alles als Monat, Woche, Tag oder Agenda, Aufgaben hakst du dort direkt ab.',
        ),
        image: CALENDAR,
        action: { label: t('Kalender öffnen'), run: () => show('calendar') },
      },
      {
        title: t('Vorlagen als Galerie'),
        text: t(
          'Unter „Vorlagen“ in der Seitenleiste siehst du jede Vorlage als kleine Seite. Fertige gibt es für Tagebuch, Protokolle, Sprints und mehr – und im Marktplatz ganze Pakete.',
        ),
        image: GALLERY,
        action: { label: t('Vorlagen ansehen'), run: () => show('templates') },
      },
      {
        title: t('Erinnerungen am Morgen'),
        text: t(
          'Auf Wunsch sagt dir Snowfox jeden Morgen, was heute ansteht – fällige Aufgaben, Notizen des Tages, Neues im Posteingang. Per E-Mail und als Mitteilung aufs Handy. Einschalten unter Einstellungen → Notizen und Start.',
        ),
        image: REMINDER,
      },
      {
        title: t('Sicherungen von selbst'),
        text: t(
          'Snowfox kann sich jetzt täglich oder wöchentlich selbst sichern – auf Wunsch mit einer Kopie in deiner Nextcloud oder auf dem NAS. Das richtet ein Admin unter Einstellungen → Sichern und Einlesen ein.',
        ),
        image: BACKUP,
      },
      {
        title: t('Deine Seitenleiste'),
        text: t(
          'Was du nicht brauchst, schaltest du unter Einstellungen → Notizen und Start ab – Kalender, Vorlagen, Mediathek und mehr. Neues im Posteingang zeigt jetzt ein roter Punkt.',
        ),
        image: SIDEBAR,
      },
      {
        title: t('Umziehen leicht gemacht'),
        text: t(
          'Notizen aus Obsidian, Notion und Evernote liest Snowfox samt Ordnern, Bildern und Anhängen ein – und gibt sie als Markdown-Ordner oder ENEX auch wieder heraus. Beides unter Einstellungen → Sichern und Einlesen.',
        ),
        image: MOVE,
      },
    ],
  },
]

/** The release the account has seen once the dialog is through. */
export const LATEST_NEWS = RELEASES[0]?.id ?? ''

/**
 * Shows what came since `seen` – nothing when there is nothing new. An
 * account that never saw any news (it is older than this dialog) gets the
 * latest release only, not the whole history.
 */
export function showWhatsNew(seen: string, show: (view: string) => void, onDone: (id: string) => void): boolean {
  const releases = seen === '' ? RELEASES.slice(0, 1) : RELEASES.filter((release) => release.id > seen)
  const steps = releases.flatMap((release) => release.steps(show))
  if (steps.length === 0) return false
  openStepDialog(steps, { kicker: t('Neu in Snowfox'), finish: t('Alles klar'), onDone: () => onDone(LATEST_NEWS) })
  return true
}

/** Again on request (Einstellungen → Dieses Gerät): the latest release. */
export function showLatestNews(show: (view: string) => void): void {
  const steps = RELEASES[0]?.steps(show) ?? []
  if (steps.length > 0)
    openStepDialog(steps, { kicker: t('Neu in Snowfox'), finish: t('Alles klar'), onDone: () => {} })
}
