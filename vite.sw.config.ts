import { defineConfig } from 'vite'

/**
 * The service worker as one classic script with a fixed name
 * (`public/build/sw.js`): PwaController serves it from the app root, which is
 * the only way it may control every page below. Runs after the main build,
 * so the build directory must not be emptied.
 */
export default defineConfig({
  publicDir: false,
  build: {
    outDir: 'public/build',
    emptyOutDir: false,
    copyPublicDir: false,
    lib: {
      entry: 'resources/js/sw.ts',
      formats: ['iife'],
      name: 'serviceWorker',
      fileName: () => 'sw.js',
    },
  },
})
