/**
 * Short preview text without markdown characters – for note lists in the
 * offline view. Mirrors App\Support\Text\Markdown::plainText() on the server; the
 * shared test fixture keeps both in step.
 */
export function markdownToPlainText(markdown: string, maxLength = 160): string {
  const text = markdown
    .replace(/```[\s\S]*?```/g, ' ')
    .replace(/\[\[[^\]|]+\|([^\]]*)\]\]/g, '$1')
    .replace(/\[\[([^\]]+)\]\]/g, '$1')
    .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
    .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
    .replace(/^\s{0,3}#{1,6}\s+/gm, '')
    .replace(/^\s{0,3}(?:>\s*)+\[!\w+\][+-]?[^\S\n]*/gm, '')
    .replace(/^\s{0,3}>\s?/gm, '')
    .replace(/^\s*[-*+]\s+\[[ x]\]\s*/gim, '')
    .replace(/^\s*[-*+]\s+/gm, '')
    .replace(/^\s*\d+\.\s+/gm, '')
    .replace(/^\s*(---|\*\*\*|___)\s*$/gm, ' ')
    // Tables: the separator row disappears, the pipes become separators –
    // otherwise the preview would show a row of pipes instead of the content.
    .replace(/^\s*\|?[\s:|-]*-{2,}[\s:|-]*\|?\s*$/gm, ' ')
    .replace(/^\s*\|(.+)\|\s*$/gm, (_line, content: string) =>
      content
        .split('|')
        .map((cell) => cell.trim())
        .filter(Boolean)
        .join(' · '),
    )
    .replace(/[*_~`=]{1,3}/g, '')
    .replace(/<\/?[^>]+>/g, '')
    .replace(/\s+/g, ' ')
    .trim()
  return text.length > maxLength ? `${text.slice(0, maxLength).trimEnd()}…` : text
}

/**
 * The markdown with the hidden part of every block to reveal left out – for
 * the list preview, which would otherwise give the first answer away.
 * Mirrors App\Support\Text\Markdown::covered().
 */
export function coveredMarkdown(markdown: string): string {
  return markdown.replace(/^( {0,3}>[^\S\n]*\[!\w+\]-[^\n]*)(?:\n {0,3}>[^\n]*)*/gm, '$1')
}
