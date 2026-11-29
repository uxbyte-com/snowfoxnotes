/**
 * Dialogs that live only in the browser: confirm, ask for a name, menus on
 * the phone. Dialogs with server content (versions, templates …) are Livewire
 * views and only share the look.
 */
import { t } from '../lib/i18n'
import { lockScroll } from '../lib/scroll-lock'
import { fill, h, type Child } from './dom'

/** Everything the Tab key can reach. */
const FOCUSABLE =
  'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
/** A press that moved further than this is a swipe, not a tap beside the dialog. */
const TAP_TOLERANCE = 10

export interface DialogHandle {
  box: HTMLDivElement
  close: () => void
}

export interface DialogOptions {
  build: (box: HTMLDivElement, close: () => void) => void
  onClose?: () => void
  labelledBy?: string
  wide?: boolean
}

/** Keeps Tab inside the dialog instead of wandering to the page behind it. */
function trapFocus(event: KeyboardEvent, box: HTMLElement): void {
  const items = Array.from(box.querySelectorAll<HTMLElement>(FOCUSABLE))
  const first = items[0]
  const last = items[items.length - 1]
  if (!first || !last) {
    event.preventDefault()
    return
  }
  if (event.shiftKey && (document.activeElement === first || document.activeElement === box)) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

/**
 * Tapping beside the dialog closes it – but only on release and only if the
 * finger stayed put. Otherwise a swipe attempt next to the dialog would close
 * it by accident.
 */
function closeOnTapOutside(overlay: HTMLElement, close: () => void): void {
  let press: { x: number; y: number } | null = null
  overlay.addEventListener('pointerdown', (event) => {
    press = event.target === overlay ? { x: event.clientX, y: event.clientY } : null
  })
  overlay.addEventListener('pointerup', (event) => {
    const start = press
    press = null
    if (!start || event.target !== overlay) return
    if (Math.hypot(event.clientX - start.x, event.clientY - start.y) > TAP_TOLERANCE) return
    close()
  })
}

/**
 * Opens a dialog. `build` fills the box; `onClose` runs exactly once, whether
 * via Escape, tapping beside it or `close()`.
 */
export function openDialog(options: DialogOptions): DialogHandle {
  const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null
  const unlock = lockScroll('all')
  const box = h('div', {
    class: `dialog${options.wide ? ' dialog--wide' : ''}`,
    role: 'dialog',
    'aria-modal': 'true',
    'aria-labelledby': options.labelledBy,
    tabindex: '-1',
  })
  const overlay = h('div', { class: 'overlay overlay--dim' }, box)
  let closed = false

  const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
      event.stopPropagation()
      close()
    } else if (event.key === 'Tab') {
      trapFocus(event, box)
    }
  }

  const close = () => {
    if (closed) return
    closed = true
    window.removeEventListener('keydown', onKey, true)
    overlay.remove()
    unlock()
    options.onClose?.()
    if (previous && document.contains(previous)) previous.focus()
  }

  window.addEventListener('keydown', onKey, true)
  closeOnTapOutside(overlay, close)
  options.build(box, close)
  document.body.append(overlay)
  const auto = box.querySelector<HTMLElement>('[autofocus]')
  ;(auto ?? box).focus()
  if (auto instanceof HTMLInputElement) auto.select()
  return { box, close }
}

export interface DialogFrame {
  title: string
  /** Id of the title – the box's `aria-labelledby` points at it. */
  titleId: string
  text?: string
  /** Everything between the text and the action row; empty slots are skipped. */
  content?: Child[]
  /** Buttons of the action row – without them there is none (a form may carry its own). */
  actions?: Node[]
}

/** The usual frame of a small dialog: title, optional text, content, action row. */
export function dialogFrame(box: HTMLElement, frame: DialogFrame): void {
  fill(
    box,
    h('h2', { class: 'dialog__title', id: frame.titleId }, frame.title),
    frame.text ? h('p', { class: 'dialog__text' }, frame.text) : null,
    ...(frame.content ?? []),
    frame.actions ? h('div', { class: 'dialog__actions' }, ...frame.actions) : null,
  )
}

export interface ConfirmOptions {
  title: string
  text?: string
  confirmLabel?: string
  cancelLabel?: string
  /** Destructive actions are red by default; `false` makes the button the primary color. */
  danger?: boolean
}

export function confirmDialog(options: ConfirmOptions): Promise<boolean> {
  return new Promise((resolve) => {
    let result = false
    openDialog({
      labelledBy: 'confirm-title',
      onClose: () => resolve(result),
      build: (box, close) => {
        const confirm = h(
          'button',
          {
            type: 'button',
            class: `button ${options.danger === false ? 'button--primary' : 'button--danger'}`,
            autofocus: true,
            onclick: () => {
              result = true
              close()
            },
          },
          options.confirmLabel ?? t('Löschen'),
        )
        dialogFrame(box, {
          title: options.title,
          titleId: 'confirm-title',
          text: options.text,
          actions: [
            h('button', { type: 'button', class: 'button', onclick: close }, options.cancelLabel ?? t('Abbrechen')),
            confirm,
          ],
        })
      },
    })
  })
}

/** Says something and offers only "OK" – for a refusal there is nothing to choose. */
export function noticeDialog(title: string, text: string): Promise<void> {
  return new Promise((resolve) => {
    openDialog({
      labelledBy: 'notice-title',
      onClose: () => resolve(),
      build: (box, close) => {
        dialogFrame(box, {
          title,
          titleId: 'notice-title',
          text,
          actions: [
            h('button', { type: 'button', class: 'button button--primary', autofocus: true, onclick: close }, 'OK'),
          ],
        })
      },
    })
  })
}

export interface PromptOptions {
  title: string
  text?: string
  label?: string
  value?: string
  placeholder?: string
  maxLength?: number
  confirmLabel?: string
  /** May react to the input – e.g. to show what a label will be stored as. */
  hint?: (value: string) => string
  validate?: (value: string) => boolean
}

export function promptDialog(options: PromptOptions): Promise<string | null> {
  return new Promise((resolve) => {
    let result: string | null = null
    openDialog({
      labelledBy: 'prompt-title',
      onClose: () => resolve(result),
      build: (box, close) => {
        const input = h('input', {
          class: 'field__input',
          value: options.value ?? '',
          placeholder: options.placeholder,
          maxlength: options.maxLength,
          autofocus: true,
        })
        const hint = options.hint ? h('span', { class: 'field__hint' }) : null
        const submit = h(
          'button',
          { type: 'submit', class: 'button button--primary' },
          options.confirmLabel ?? t('Anlegen'),
        )
        const update = () => {
          if (hint && options.hint) hint.textContent = options.hint(input.value)
          submit.disabled = options.validate ? !options.validate(input.value) : input.value.trim() === ''
        }
        input.addEventListener('input', update)
        update()
        const form = h(
          'form',
          {
            onsubmit: (event: Event) => {
              event.preventDefault()
              if (submit.disabled) return
              result = input.value
              close()
            },
          },
          h('label', { class: 'field' }, h('span', { class: 'field__label' }, options.label ?? t('Name')), input, hint),
          h(
            'div',
            { class: 'dialog__actions' },
            h('button', { type: 'button', class: 'button', onclick: close }, t('Abbrechen')),
            submit,
          ),
        )
        dialogFrame(box, { title: options.title, titleId: 'prompt-title', text: options.text, content: [form] })
      },
    })
  })
}
