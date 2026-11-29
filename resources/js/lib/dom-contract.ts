/**
 * Names shared between Blade, CSS and TypeScript: data attributes the server
 * renders and CSS classes TypeScript looks up. Change a value here only
 * together with the Blade/CSS side.
 */

/** `dataset` keys of attributes the layout renders on `<html>`. */
export const HtmlData = {
  /** Role of the signed-in account: admin | user | reader. */
  role: 'role',
  /** '1' when the account may use the AI. */
  ai: 'ai',
  /** Id of the signed-in account – whose offline data lies on this device (offline/device-data.ts). */
  account: 'account',
  /** Number of PDFs waiting for text recognition. */
  pdfText: 'pdfText',
  /** App root for URLs (see lib/urls.ts). */
  base: 'base',
  /** The account's preferences as JSON (stores/prefs.ts) – absent on pages for guests. */
  prefs: 'prefs',
  /** What the instance is called (App\Settings\Branding) – Snowfox Notes unless set. */
  brandName: 'brandName',
  brandAccent: 'brandAccent',
  /** Address of the instance's own logo – absent: the Snowfox icon in the accent colour. */
  brandLogo: 'brandLogo',
} as const

/** `dataset` keys of attributes set by TypeScript on elements. */
export const ElementData = {
  /** The PDF viewer writes the visible page onto its host (`data-current-page`). */
  currentPage: 'currentPage',
  /** The tag field carries its note's last label (`data-last-tag`) – re-rendered on every change. */
  lastTag: 'lastTag',
} as const

/** CSS classes TypeScript puts on elements it builds and other modules look up. */
export const CssClass = {
  /** A formatting bar above the text (main row and table row). */
  editorToolbar: 'editor__toolbar',
} as const

/** CSS selectors TypeScript relies on. */
export const Selector = {
  app: '.app',
  pdfHost: '.pdf-host',
  editorTitle: '.editor__title',
  editorToolbar: `.${CssClass.editorToolbar}`,
  sidebar: '.sidebar',
  /** What the list renders about itself (`data-view`, `data-templates`, …) – its component is the closest `wire:id`. */
  noteListMeta: '.notelist [data-list-meta]',
} as const

/** Query parameters of the page URLs (German, part of bookmarked links). */
export const QueryParam = {
  /** The open note. */
  note: 'notiz',
  /** The selected list view. */
  view: 'ansicht',
  /** The open settings panel. */
  section: 'bereich',
} as const

export function queryParam(name: (typeof QueryParam)[keyof typeof QueryParam]): string | null {
  return new URLSearchParams(window.location.search).get(name)
}
