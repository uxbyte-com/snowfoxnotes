/**
 * pdf.js is large – it is loaded with the first PDF, not at start-up.
 *
 * Scripts inside documents do not run: `getDocument` executes no PDF
 * JavaScript. For the same reason version 6 is used: in 5.x a crafted PDF
 * could run arbitrary JavaScript.
 */
let loading: Promise<typeof import('pdfjs-dist')> | null = null

export function pdfjs(): Promise<typeof import('pdfjs-dist')> {
  if (!loading) {
    loading = import('pdfjs-dist').then(async (lib) => {
      const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url')
      lib.GlobalWorkerOptions.workerSrc = worker.default
      return lib
    })
  }
  return loading
}
