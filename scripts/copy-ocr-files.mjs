// Puts what Tesseract needs under public/ocr, so scans are read without any request to another server.
// The core comes as .wasm.js with the WebAssembly inside: a host that serves .wasm wrongly cannot break it.
import { copyFileSync, mkdirSync, rmSync } from 'node:fs'
import { join } from 'node:path'

const target = 'public/ocr'
const files = [
  'node_modules/tesseract.js/dist/worker.min.js',
  'node_modules/tesseract.js-core/tesseract-core-simd-lstm.wasm.js',
  // Apache 2.0 wants its text to travel with the files.
  'node_modules/tesseract.js-core/LICENSE',
  'node_modules/@tesseract.js-data/deu/4.0.0_best_int/deu.traineddata.gz',
  'node_modules/@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz',
]

rmSync(target, { recursive: true, force: true })
mkdirSync(target, { recursive: true })
for (const file of files) copyFileSync(file, join(target, file.split('/').pop()))
