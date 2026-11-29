import { defineConfig } from 'vitest/config'
import { fileURLToPath } from 'node:url'

export default defineConfig({
  resolve: {
    alias: {
      'livewire-esm': fileURLToPath(new URL('./vendor/livewire/livewire/dist/livewire.esm.js', import.meta.url)),
    },
  },
  test: {
    // Pure modules run in Node; DOM-touching tests opt in with `// @vitest-environment happy-dom`.
    environment: 'node',
    include: ['resources/js/**/*.test.ts'],
    coverage: { provider: 'v8', include: ['resources/js/lib/**'] },
  },
})
