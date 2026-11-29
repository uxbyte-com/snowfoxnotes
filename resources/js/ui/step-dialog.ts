/**
 * A dialog that leads through a few steps – a drawing, a title, a text, dots
 * for where you are, Back and Next. The tour (ui/tour.ts) and the news of an
 * update (ui/whats-new.ts) both use it.
 */
import { t } from '../lib/i18n'
import { openDialog } from './dialog'
import { fill, h } from './dom'

export interface Step {
  title: string
  text: string
  /** Inline SVG markup (static, from the calling module). */
  image: string
  /** A way to try it right away – closes the dialog first. */
  action?: { label: string; run: () => void }
}

/** A schematic drawing of 200 × 110 – the classes of resources/css/components/menus.css (.tour__…) colour it in light and dark. */
export const drawing = (body: string): string =>
  `<svg viewBox="0 0 200 110" class="tour__svg" aria-hidden="true">${body}</svg>`

export interface StepDialogOptions {
  /** Small line above the title, such as "Neu". */
  kicker?: string
  /** The last step's button. */
  finish: string
  onDone: () => void
}

export function openStepDialog(steps: Step[], options: StepDialogOptions): void {
  openDialog({
    labelledBy: 'step-dialog-title',
    onClose: options.onDone,
    build: (box, close) => {
      const goTo = (next: number): void => {
        if (next < 0 || next >= steps.length) {
          close()
          return
        }
        renderStep(box, steps, next, options, goTo, close)
      }
      goTo(0)
    },
  })
}

function renderStep(
  box: HTMLElement,
  steps: Step[],
  index: number,
  options: StepDialogOptions,
  goTo: (index: number) => void,
  close: () => void,
): void {
  const step = steps[index]
  if (!step) return
  const first = index === 0
  const last = index === steps.length - 1
  const image = h('div', { class: 'tour__image' })
  image.innerHTML = step.image
  const action = step.action
  box.replaceChildren()
  fill(
    box,
    h(
      'div',
      { class: 'tour' },
      image,
      options.kicker ? h('p', { class: 'tour__kicker' }, options.kicker) : null,
      h('h2', { class: 'dialog__title', id: 'step-dialog-title' }, step.title),
      h('p', { class: 'dialog__text' }, step.text),
      action
        ? h(
            'p',
            { class: 'tour__action' },
            h(
              'button',
              {
                type: 'button',
                class: 'text-button',
                onclick: () => {
                  close()
                  action.run()
                },
              },
              action.label,
            ),
          )
        : null,
      steps.length > 1
        ? h(
            'div',
            { class: 'tour__dots', 'aria-hidden': 'true' },
            ...steps.map((_, i) => h('span', { class: `tour__dot${i === index ? ' tour__dot--active' : ''}` })),
          )
        : null,
      h(
        'div',
        { class: 'dialog__actions' },
        // "Skip" on the first step closes: goTo(-1) is out of range.
        h(
          'button',
          { type: 'button', class: 'button', onclick: () => goTo(index - 1) },
          first ? t('Überspringen') : t('Zurück'),
        ),
        h(
          'button',
          { type: 'button', class: 'button button--primary', autofocus: true, onclick: () => goTo(index + 1) },
          last ? options.finish : t('Weiter'),
        ),
      ),
    ),
  )
  box.querySelector<HTMLElement>('.button--primary')?.focus()
}
