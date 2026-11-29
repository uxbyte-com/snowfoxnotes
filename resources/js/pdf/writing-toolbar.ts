/**
 * The tool row of the writing view: read/pen/marker/eraser/comment, colors
 * and widths of the tool in hand, zoom, undo and download.
 */
import { t } from '../lib/i18n'
import { haptic } from '../lib/haptics'
import { h, iconElement } from '../ui/dom'
import type { InkMode, InkTool } from './ink-layer'
import { iconButton } from './status-bar'
import { MAX_ZOOM, MIN_ZOOM } from './zoom'

const COLORS = ['#1c1c1e', '#0a84ff', '#ff3b30', '#34c759', '#ff9f0a'] as const
/** Stroke widths as fractions of the page width – fine, medium, bold. */
const WIDTHS = { pen: [0.0016, 0.003, 0.0055], marker: [0.014, 0.024, 0.038] } as const
/** Names of the three widths – in the page language, read when the bar is drawn. */
const widthLabels = () => [t('Fein'), t('Mittel'), t('Kräftig')]

type DrawingTool = 'pen' | 'marker'

interface ToolSettings {
  color: string
  widthIndex: number
}

/*
 * Every tool remembers its color and width.
 *
 * Whoever grabs the highlighter wants yellow and wide; whoever goes back to
 * the pen wants black and fine again – without setting it anew. One shared set
 * for both would mean two extra taps after every switch.
 *
 * Remembered for the whole session, not just one opening of the surface:
 * whoever works through a script opens it often.
 */
const toolSettings: Record<DrawingTool, ToolSettings> = {
  pen: { color: COLORS[0], widthIndex: 1 },
  marker: { color: COLORS[4], widthIndex: 1 },
}

function drawingTool(mode: InkMode): DrawingTool {
  return mode === 'marker' ? 'marker' : 'pen'
}

/** The tool in hand for `mode`, with the color and width remembered for it. */
export function inkTool(mode: InkMode): InkTool {
  const tool = drawingTool(mode)
  const settings = toolSettings[tool]
  return { mode, color: settings.color, width: WIDTHS[tool][settings.widthIndex] ?? WIDTHS[tool][1] }
}

export interface WritingToolbarActions {
  onMode: (mode: InkMode) => void
  zoomOut: () => void
  zoomIn: () => void
  undo: () => void
  download: (button: HTMLButtonElement) => void
}

export class WritingToolbar {
  readonly element: HTMLDivElement
  private readonly toolButtons = new Map<InkMode, HTMLButtonElement>()
  /** Colors and widths – only while pen or marker are in hand. */
  private readonly settingsSlot = h('span', { style: { display: 'contents' } })
  private readonly smaller: HTMLButtonElement
  private readonly larger: HTMLButtonElement
  private readonly undo: HTMLButtonElement
  private mode: InkMode = 'pen'

  constructor(private readonly actions: WritingToolbarActions) {
    this.smaller = iconButton('minus', t('Kleiner'), actions.zoomOut)
    this.larger = iconButton('plus', t('Größer'), actions.zoomIn)
    this.undo = iconButton('undo', t('Letzten Strich zurücknehmen'), actions.undo)
    const download = iconButton(
      'download',
      t('Herunterladen'),
      actions.download,
      t('Herunterladen – mit allem, was draufsteht'),
    )
    this.element = h(
      'div',
      { class: 'pdf__tools', role: 'toolbar', 'aria-label': t('Werkzeuge') },
      this.toolButton('read', 'hand', t('Nur schauen'), t('Nur schauen – nichts wird geschrieben')),
      this.toolButton('pen', 'pen', t('Stift'), t('Stift')),
      this.toolButton('marker', 'highlight', t('Textmarker'), t('Textmarker')),
      this.toolButton('eraser', 'eraser', t('Radierer'), t('Radierer – entfernt ganze Striche')),
      this.toolButton('comment', 'comment', t('Kommentar'), t('Kommentar anheften')),
      this.settingsSlot,
      h('div', { class: 'pdf__spacer' }),
      this.smaller,
      this.larger,
      this.undo,
      h('span', { class: 'tool__divider' }),
      download,
    )
  }

  showMode(mode: InkMode): void {
    this.mode = mode
    for (const [each, button] of this.toolButtons) {
      button.classList.toggle('pdf__tool--on', each === mode)
      button.setAttribute('aria-pressed', String(each === mode))
    }
    this.showSettings()
  }

  refresh(state: { zoom: number; canUndo: boolean }): void {
    this.smaller.disabled = state.zoom <= MIN_ZOOM
    this.larger.disabled = state.zoom >= MAX_ZOOM
    this.undo.disabled = !state.canUndo
  }

  private toolButton(value: InkMode, icon: string, label: string, hint: string): HTMLButtonElement {
    const button = h(
      'button',
      { type: 'button', class: 'pdf__tool', title: hint, 'aria-label': label },
      iconElement(icon),
    )
    button.addEventListener('click', () => {
      haptic('select')
      this.actions.onMode(value)
    })
    this.toolButtons.set(value, button)
    return button
  }

  private showSettings(): void {
    const slot = this.settingsSlot
    slot.replaceChildren()
    if (this.mode !== 'pen' && this.mode !== 'marker') return
    const settings = toolSettings[drawingTool(this.mode)]
    slot.append(h('span', { class: 'tool__divider' }))
    for (const color of COLORS) {
      const on = settings.color === color
      const button = h('button', {
        type: 'button',
        class: `pdf__color${on ? ' pdf__color--on' : ''}`,
        style: { background: color },
        title: t('Farbe'),
        'aria-label': t('Farbe :color', { color }),
        'aria-pressed': String(on),
      })
      button.addEventListener('click', () => {
        settings.color = color
        this.showSettings()
      })
      slot.append(button)
    }
    slot.append(h('span', { class: 'tool__divider' }))
    widthLabels().forEach((label, index) => {
      const on = settings.widthIndex === index
      const button = h(
        'button',
        {
          type: 'button',
          class: `pdf__width${on ? ' pdf__width--on' : ''}`,
          title: label,
          'aria-label': label,
          'aria-pressed': String(on),
        },
        h('span', { style: { height: `${2 + index * 3}px` } }),
      )
      button.addEventListener('click', () => {
        settings.widthIndex = index
        this.showSettings()
      })
      slot.append(button)
    })
  }
}
