/*
 * Reads QR codes and shop barcodes from a photo or the camera, on this device:
 * pictures are never uploaded. The reader (about 1 MB) is loaded the first time it is used.
 */
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url'

const FORMATS = { qr: ['QRCode'], all: ['QRCode', 'EAN13', 'EAN8', 'UPCA', 'UPCE'] }
const MAX_SIDE = 2400

let reader
export function loadReader() {
  reader ||= import('zxing-wasm/reader')
    .then((m) => {
      m.prepareZXingModule({ overrides: { locateFile: () => wasmUrl } })
      return m
    })
    .catch((e) => {
      reader = null
      throw e
    })
  return reader
}

const canvas = document.createElement('canvas')

function toPixels(source, width, height) {
  const scale = Math.min(1, MAX_SIDE / Math.max(width, height))
  canvas.width = Math.round(width * scale)
  canvas.height = Math.round(height * scale)
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  ctx.drawImage(source, 0, 0, canvas.width, canvas.height)
  return ctx.getImageData(0, 0, canvas.width, canvas.height)
}

/** The code in the picture, or null. A FitSync code wins, then a barcode, then any other QR code. */
async function read(pixels, barcodes) {
  const { readBarcodes } = await loadReader()
  const found = await readBarcodes(pixels, { formats: barcodes ? FORMATS.all : FORMATS.qr, tryHarder: true, maxNumberOfSymbols: 6 })
  const texts = found.filter((r) => r.isValid && r.text).map((r) => r.text)
  return texts.find((x) => /FS-(SUP|TUB)-/i.test(x)) || (barcodes && texts.find((x) => /^\d{8,14}$/.test(x))) || texts[0] || null
}

/** From a photo file. */
export async function readCode(file, { barcodes = false } = {}) {
  const bitmap = await createImageBitmap(file)
  const pixels = toPixels(bitmap, bitmap.width, bitmap.height)
  bitmap.close?.()
  return read(pixels, barcodes)
}

/** From the current frame of a playing camera video. */
export async function readFrame(video, { barcodes = false } = {}) {
  return video?.videoWidth ? read(toPixels(video, video.videoWidth, video.videoHeight), barcodes) : null
}
