/**
 * Dictation in the assistant's panel: record, then have the server turn the
 * recording into text that lands in the input.
 *
 * Mixed into the panel's Alpine component (assistant.ts); `this` is that
 * component.
 */
import { Recording, canRecordAudio, formatDuration, transcribe } from '../assistant/dictation'
import { errorMessage } from '../lib/errors'
import { haptic } from '../lib/haptics'
import { t } from '../lib/i18n'
import type { AssistantThis as This } from './assistant'

export interface DictationState {
  recording: boolean
  transcribing: boolean
  seconds: number
  voiceError: string | null
}

export interface DictationMethods {
  canRecord(this: This): boolean
  recordTime(this: This): string
  startRecording(this: This): Promise<void>
  stopRecording(this: This, keep: boolean): Promise<void>
  appendDictation(this: This, text: string): void
}

export function assistantDictation(): DictationState & DictationMethods {
  // Runtime handles that must not become reactive Alpine state.
  let recording: Recording | null = null
  let ticker: number | undefined

  return {
    recording: false,
    transcribing: false,
    seconds: 0,
    voiceError: null,

    canRecord() {
      return this.dictation && canRecordAudio()
    },

    recordTime() {
      return formatDuration(this.seconds)
    },

    async startRecording() {
      this.voiceError = null
      try {
        const started = await Recording.start()
        // Closed while the permission prompt was up: nobody would see or stop this recording.
        if (!this.open) {
          void started.stop()
          return
        }
        recording = started
        this.recording = true
        this.seconds = 0
        ticker = window.setInterval(() => (this.seconds += 1), 1000)
        haptic('tap')
      } catch {
        this.voiceError = t('Das Mikrofon ist nicht freigegeben.')
      }
    },

    async stopRecording(keep) {
      const current = recording
      if (!current) return
      recording = null
      window.clearInterval(ticker)
      const audio = await current.stop()
      this.recording = false
      if (!keep) return
      this.transcribing = true
      try {
        this.appendDictation(await transcribe(audio))
      } catch (error) {
        this.voiceError = errorMessage(error, t('Die Übertragung ist fehlgeschlagen.'))
      } finally {
        this.transcribing = false
      }
    },

    appendDictation(text) {
      const before = this.draft.trim()
      this.draft = before ? `${before} ${text}` : text
      void this.$nextTick(() => {
        const input = this.$refs.input
        if (!input) return
        input.focus()
        this.grow(input)
      })
    },
  }
}
