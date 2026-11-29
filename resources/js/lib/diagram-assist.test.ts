import { describe, expect, it } from 'vitest'
import { buildDiagramPrompt, cleanDiagramSource } from './diagram-assist'

describe('buildDiagramPrompt', () => {
  it('sends only the request for a new diagram', () => {
    expect(buildDiagramPrompt('  Ablauf  ').user).toBe('Ablauf')
  })

  it('sends the existing diagram along for a change', () => {
    const { user } = buildDiagramPrompt('noch ein Ast', 'mindmap\n  root')
    expect(user).toContain('mindmap\n  root')
    expect(user).toContain('Ändere es so: noch ein Ast')
  })
})

describe('cleanDiagramSource', () => {
  it('removes fences and leading explanations', () => {
    expect(cleanDiagramSource('Hier ist es:\n```mermaid\nflowchart TD\n A-->B\n```\nViel Spaß')).toBe(
      'flowchart TD\n A-->B',
    )
    expect(cleanDiagramSource('Klar!\nflowchart LR\n A-->B')).toBe('flowchart LR\n A-->B')
    expect(cleanDiagramSource('```\ngraph TD\nA-->B')).toBe('graph TD\nA-->B')
  })
})
