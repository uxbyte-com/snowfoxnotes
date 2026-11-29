/**
 * Global augmentations – the only place that declares anything on `window`
 * or describes a module without its own typings.
 *
 * This is a script file (no top-level import/export) so the declarations are
 * global; referenced types are pulled in with `import()` types.
 */

/**
 * The Livewire bundle (`vendor/livewire/livewire/dist/livewire.esm.js`) ships
 * without typings. It is imported under this bare name, which `vite.config.ts`
 * and `vitest.config.ts` alias to the vendor file.
 */
declare module 'livewire-esm' {
  export const Alpine: import('./livewire').AlpineApi
  export const Livewire: import('./livewire').LivewireApi
}

interface Window {
  /** Typed bridge for Blade call sites (`NotesApp.menus.note(...)`), see `resources/js/bridge.ts`. */
  NotesApp: import('../bridge').NotesAppBridge
  /** Set by the Livewire bundle on import; absent in pages that do not load it. */
  Livewire?: import('./livewire').LivewireApi
  /** Set by the Livewire bundle on import (Livewire bundles Alpine). */
  Alpine?: import('./livewire').AlpineApi
}
