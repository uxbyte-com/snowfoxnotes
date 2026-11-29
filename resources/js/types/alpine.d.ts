/**
 * Typing for `this` inside Alpine component methods.
 *
 * Alpine binds component methods to a proxy that merges the component's own
 * state with its magic properties (`$el`, `$refs`, `$wire`, …). Declare a
 * component's state and refs once and type every method as
 * `init(this: AlpineThis<State, Refs>)` – no `any`, no per-use casts.
 */
import type { LivewireComponent } from './livewire'

/**
 * The default `$refs` shape when a component declares none. A ref inside a
 * closed `<template x-if>` does not exist – declare such refs optional.
 */
export type AlpineRefs = Record<string, HTMLElement | undefined>

/** Alpine magic properties available on `this` inside a component. */
export interface AlpineMagics<Refs extends AlpineRefs = AlpineRefs> {
  /** The element carrying `x-data`. */
  $el: HTMLElement
  /** The root element of the component (same as `$el` unless nested via `x-data` on children). */
  $root: HTMLElement
  /** Elements marked with `x-ref` inside the component. */
  $refs: Refs
  /** The Livewire component this Alpine component lives in – undefined outside Livewire. */
  $wire: LivewireComponent
  /** Reads a global Alpine store by name. */
  $store: Record<string, Record<string, unknown>>
  /** Dispatches a bubbling `CustomEvent` from `$el`. */
  $dispatch(name: string, detail?: unknown): void
  /** Resolves after Alpine has flushed pending DOM updates. */
  $nextTick(callback?: () => void): Promise<void>
  /** Runs `callback` whenever the named property (or dotted path) changes. */
  $watch<T = unknown>(property: string, callback: (value: T, previous: T) => void): void
  /** Generates a scoped id for the given name. */
  $id(name: string, key?: string | number): string
}

/**
 * `this` inside an Alpine component: the declared state plus Alpine's magics.
 *
 * `State` holds the data properties and methods, `Refs` the `x-ref` elements.
 */
export type AlpineThis<State, Refs extends AlpineRefs = AlpineRefs> = State & AlpineMagics<Refs>
