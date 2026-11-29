/**
 * Dictation: record from the microphone and let the server transcribe it.
 */
import { Endpoint } from '../lib/endpoints'
import { readErrorMessage, requestHeaders } from '../lib/http'
import { language, t } from '../lib/i18n'
import { url } from '../lib/urls'

/** OpenAI accepts at most 25 MB. */
const MAX_AUDIO_BYTES = 25 * 1024 * 1024
const PREFERRED_TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg']
const FALLBACK_TYPE = 'audio/webm'

export function canRecordAudio(): boolean {
  return typeof MediaRecorder !== 'undefined' && typeof navigator.mediaDevices?.getUserMedia === 'function'
}

/** `m:ss` for a number of seconds. */
export function formatDuration(seconds: number): string {
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
}

function fileExtension(mimeType: string): string {
  if (mimeType.includes('mp4')) return 'mp4'
  if (mimeType.includes('ogg')) return 'ogg'
  return 'webm'
}

export class Recording {
  private readonly chunks: Blob[] = []

  private constructor(private readonly recorder: MediaRecorder) {
    recorder.ondataavailable = (event) => {
      if (event.data.size > 0) this.chunks.push(event.data)
    }
    recorder.start()
  }

  /** Asks for the microphone and starts recording; throws when access is denied. */
  static async start(): Promise<Recording> {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
    const type = PREFERRED_TYPES.find((candidate) => MediaRecorder.isTypeSupported(candidate))
    return new Recording(new MediaRecorder(stream, type ? { mimeType: type } : undefined))
  }

  /** Stops recording and releases the microphone; resolves with the audio. */
  stop(): Promise<Blob> {
    const release = () => this.recorder.stream.getTracks().forEach((track) => track.stop())
    // Already ended by itself (iOS ends the track in the background) – stop() would throw.
    if (this.recorder.state === 'inactive') {
      release()
      return Promise.resolve(new Blob(this.chunks, { type: this.mimeType }))
    }
    return new Promise((resolve) => {
      this.recorder.onstop = () => {
        release()
        resolve(new Blob(this.chunks, { type: this.mimeType }))
      }
      this.recorder.stop()
    })
  }

  get mimeType(): string {
    return this.recorder.mimeType || FALLBACK_TYPE
  }
}

/** Sends the audio to the server and returns the recognised text; throws a user-facing error otherwise. */
export async function transcribe(audio: Blob): Promise<string> {
  if (audio.size === 0) throw new Error(t('Die Aufnahme ist leer geblieben.'))
  if (audio.size > MAX_AUDIO_BYTES) throw new Error(t('Die Aufnahme ist zu lang. Höchstens 25 MB sind möglich.'))
  const form = new FormData()
  form.append('file', audio, `aufnahme.${fileExtension(audio.type)}`)
  // The language spoken is the page's: "de" or "en" (ISO 639-1, as the transcription expects).
  form.append('language', language())
  const response = await fetch(url(Endpoint.assistantTranscribe), {
    method: 'POST',
    credentials: 'same-origin',
    headers: requestHeaders(),
    body: form,
  })
  if (!response.ok) throw new Error(await readErrorMessage(response, t('Die Übertragung ist fehlgeschlagen.')))
  const { text } = (await response.json().catch(() => ({}))) as { text?: unknown }
  if (typeof text !== 'string' || text === '') throw new Error(t('Es war nichts Verständliches zu hören.'))
  return text
}
