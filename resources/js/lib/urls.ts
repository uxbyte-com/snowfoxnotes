/**
 * Addresses of the app. It may run in a sub-directory, so the root comes from
 * the server (`data-base` on `<html>`) instead of a hard-coded `/`.
 */
import { Endpoint } from './endpoints'

function baseUrl(): string {
  return (document.documentElement.dataset.base ?? '').replace(/\/$/, '')
}

export function url(path: string): string {
  return `${baseUrl()}/${path.replace(/^\//, '')}`
}

export function fileUrl(id: string): string {
  return url(Endpoint.file(id))
}

/** CSRF token for our own requests next to Livewire's. */
export function csrfToken(): string {
  return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''
}
