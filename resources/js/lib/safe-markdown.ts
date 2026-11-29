/**
 * Shows markdown from the assistant's answers.
 *
 * The text comes from a model – so it never lands in the page as raw HTML.
 * HTML in the text is escaped, links may only point to http(s) and mailto and
 * open in a new tab, images are dropped.
 */
import { Marked } from 'marked'

function escapeMarkup(text: string): string {
  return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

/**
 * Raw HTML in the text – the only way markup could get in – is shown as text.
 * Everything else goes through marked untouched: escaping the whole text
 * beforehand would print `&lt;` inside code and break `>` quotes and
 * `<https://…>` links.
 */
const marked = new Marked({
  gfm: true,
  breaks: true,
  async: false,
  renderer: {
    html: ({ text }) => escapeMarkup(text),
  },
})

const ALLOWED_LINK = /^(https?:|mailto:)/i

export function safeMarkdown(text: string): string {
  const html = marked.parse(text) as string
  const doc = new DOMParser().parseFromString(html, 'text/html')
  for (const anchor of Array.from(doc.querySelectorAll('a'))) {
    if (!ALLOWED_LINK.test(anchor.getAttribute('href') ?? '')) {
      anchor.replaceWith(doc.createTextNode(anchor.textContent ?? ''))
      continue
    }
    anchor.setAttribute('target', '_blank')
    anchor.setAttribute('rel', 'noopener noreferrer')
  }
  for (const image of Array.from(doc.querySelectorAll('img'))) image.remove()
  return doc.body.innerHTML
}
