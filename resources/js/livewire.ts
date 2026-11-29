/**
 * Livewire ships Alpine. Both are re-exported from here so our own Alpine
 * components and Livewire share the same instance.
 *
 * `livewire-esm` is a Vite alias for the vendor bundle; its typings live in
 * `types/globals.d.ts` and `types/livewire.d.ts`.
 */
import { Alpine as AlpineInstance, Livewire as LivewireInstance } from 'livewire-esm'
import type { AlpineApi, LivewireApi } from './types/livewire'

export const Alpine: AlpineApi = AlpineInstance
export const Livewire: LivewireApi = LivewireInstance
