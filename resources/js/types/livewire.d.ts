/**
 * Minimal typings for the Livewire 4 ESM bundle (which ships Alpine).
 *
 * Only the surface this app uses is described; everything else is left out on
 * purpose so the vendor file can change without breaking the build.
 */

/** A plain object with string keys – the shape Alpine components and stores have. */
export type AlpineData = Record<string, unknown>

/** Factory passed to `Alpine.data()`; `config` is whatever the Blade `x-data="name(...)"` call hands over. */
export type AlpineComponentFactory = (...args: never[]) => object

export interface AlpineApi {
  /** Registers a reusable `x-data` component under `name`. */
  data(name: string, factory: AlpineComponentFactory): void
  /** Registers a global store; `Alpine.store(name)` without a value reads it back. */
  store(name: string, value: object): void
  store(name: string): AlpineData
  /** Wraps a plain object into a reactive proxy – mutations re-render bound markup. */
  reactive<T extends object>(value: T): T
  /** Returns the raw (non-proxied) object behind a reactive one. */
  raw<T extends object>(value: T): T
  nextTick(callback?: () => void): Promise<void>
}

/**
 * The server-side component as seen through `$wire`.
 *
 * Methods declared here are those called by name from TypeScript; anything
 * else is reachable through the index signature and resolves to `unknown`.
 */
export interface LivewireComponentCore {
  /** Calls a public method on the PHP component. */
  call(method: string, ...params: unknown[]): Promise<unknown>
  /** Sets a public property on the PHP component (`live` = send immediately). */
  set(property: string, value: unknown, live?: boolean): Promise<void>
  /** Dispatches a Livewire event to all components listening for it. */
  dispatch(event: string, params?: Record<string, unknown>): void
  /** Two-way binds a property with the Alpine state it is used in. */
  entangle<T = unknown>(property: string, live?: boolean): T
  /** Re-renders the component. */
  $refresh(): Promise<void>
}

/**
 * Every public PHP method is callable by name (`$wire.saveContent(...)`); its
 * return type is not known here, so callers narrow the `unknown` they get.
 * An intersection (not a member index signature) keeps `dispatch`/`entangle`
 * with their real return types.
 */
export type LivewireComponent = LivewireComponentCore & {
  [method: string]: (...args: unknown[]) => Promise<unknown>
}

export interface LivewireApi {
  /** Boots Livewire and Alpine; call exactly once per page. */
  start(): void
  /** Dispatches a global event (`#[On('…')]` on the PHP side, `x-on:name.window` in Blade). */
  dispatch(event: string, params?: Record<string, unknown>): void
  /** Listens for a global Livewire event dispatched by the server or another component. */
  on(event: string, callback: (params: Record<string, unknown>) => void): () => void
  /** Finds a component by its Livewire id. */
  find(id: string): LivewireComponent | undefined
  /** The first component on the page. */
  first(): LivewireComponent | undefined
  /** All components by their PHP component name. */
  getByName(name: string): LivewireComponent[]
  all(): LivewireComponent[]
  /** Registers a lifecycle hook (`request`, `commit`, `morphed`, …). */
  hook(name: string, callback: (...args: unknown[]) => void): void
}
