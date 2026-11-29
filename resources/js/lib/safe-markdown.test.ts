// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest'
import { safeMarkdown } from './safe-markdown'

describe('safeMarkdown', () => {
  it('escapes HTML from the model', () => {
    expect(safeMarkdown('<script>alert(1)</script> **fett**')).toContain('&lt;script&gt;')
    expect(safeMarkdown('**fett**')).toContain('<strong>fett</strong>')
  })

  it('keeps only http(s) and mailto links and opens them in a new tab', () => {
    const html = safeMarkdown('[gut](https://example.com) [böse](javascript:alert(1))')
    expect(html).toContain('href="https://example.com"')
    expect(html).toContain('target="_blank"')
    expect(html).not.toContain('javascript:')
  })

  it('drops images', () => {
    expect(safeMarkdown('![x](https://example.com/a.png)')).not.toContain('<img')
  })

  it('escapes inline HTML too', () => {
    const html = safeMarkdown('Text mit <img src=x onerror=alert(1)> darin')
    expect(html).not.toContain('<img')
    expect(html).toContain('&lt;img')
  })

  it('shows code, quotes and autolinks as written', () => {
    expect(safeMarkdown('`a < b && c`')).toContain('<code>a &lt; b &amp;&amp; c</code>')
    expect(safeMarkdown('> Zitat')).toContain('<blockquote>')
    expect(safeMarkdown('<https://example.com>')).toContain('href="https://example.com"')
  })
})
