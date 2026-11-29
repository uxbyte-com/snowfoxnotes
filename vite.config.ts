import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import { fileURLToPath } from 'node:url'

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.ts', 'resources/js/offline.ts'],
      refresh: true,
    }),
  ],
  resolve: {
    alias: {
      // Livewire ships Alpine; the bundle has no typings, so it is imported under
      // this stable name and typed in resources/js/types/globals.d.ts.
      'livewire-esm': fileURLToPath(new URL('./vendor/livewire/livewire/dist/livewire.esm.js', import.meta.url)),
    },
  },
  build: {
    // Mermaid and pdf.js are large but loaded on demand only.
    chunkSizeWarningLimit: 2500,
  },
  server: {
    watch: {
      ignored: ['**/storage/framework/views/**'],
    },
  },
})
