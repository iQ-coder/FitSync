import { useEffect, useRef, useState } from 'react'
import { loadReader, readCode, readFrame } from '../lib/readCode'
import { usePrefs } from '../lib/prefs'
import { Button, Field, Input } from './ui'

/**
 * Camera QR scanner with two fallbacks: scanning a photo of the code and
 * typing the code by hand. Calls onScan(text) once per distinct code.
 * barcodes: also read shop barcodes (EAN / UPC).
 */
export default function QrScanner({ onScan, busy, placeholder, continuous = false, barcodes = false }) {
  const { t } = usePrefs()
  const video = useRef(null)
  const last = useRef({ text: null, at: 0 })
  const [running, setRunning] = useState(false)
  const [error, setError] = useState(null)
  const [reading, setReading] = useState(false)
  const [manual, setManual] = useState('')
  const onScanRef = useRef(onScan)
  useEffect(() => {
    onScanRef.current = onScan
  })

  const handle = (text) => {
    const now = Date.now()
    // Ignore the same code read again within 4 seconds.
    if (last.current.text === text && now - last.current.at < 4000) return
    last.current = { text, at: now }
    onScanRef.current(text)
  }

  // The camera runs while `running` is true; leaving the page or stopping turns it off.
  useEffect(() => {
    if (!running) return undefined
    let stream = null
    let timer = null
    let ended = false

    const look = async () => {
      let text = null
      try {
        text = await readFrame(video.current, { barcodes })
      } catch {
        // A frame that cannot be read is skipped.
      }
      if (ended) return
      if (text) {
        handle(text)
        if (!continuous) {
          setRunning(false)
          return
        }
      }
      timer = setTimeout(look, 150)
    }

    const begin = async () => {
      try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } })
        if (ended) return
        video.current.srcObject = stream
        await video.current.play()
        await loadReader()
        if (!ended) look()
      } catch {
        if (ended) return
        setError(t('Camera is not available. Allow camera access, upload a photo of the code, or type it below.'))
        setRunning(false)
      } finally {
        if (ended) stream?.getTracks().forEach((track) => track.stop())
      }
    }
    begin()

    return () => {
      ended = true
      clearTimeout(timer)
      stream?.getTracks().forEach((track) => track.stop())
    }
  }, [running, continuous, barcodes, t])

  const fromFile = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    setError(null)
    setReading(true)
    setRunning(false)
    try {
      const text = await readCode(file, { barcodes })
      if (text) {
        last.current = { text: null, at: 0 }
        handle(text)
      } else {
        setError(barcodes ? t('No barcode or QR code was found. Take the photo close to the barcode, in good light and without glare.') : t('No QR code was found in this image.'))
      }
    } catch {
      setError(t('This photo could not be read. Try another one.'))
    } finally {
      setReading(false)
    }
  }

  return (
    <div className="scanner">
      {running ? <video ref={video} className="scanner-view" muted playsInline /> : <div className="scanner-placeholder">⌗</div>}
      <div className="row gap-sm wrap center-row">
        {running ? (
          <Button variant="ghost" onClick={() => setRunning(false)}>
            {t('Stop camera')}
          </Button>
        ) : (
          <Button
            onClick={() => {
              setError(null)
              last.current = { text: null, at: 0 }
              setRunning(true)
            }}
          >📷 {t('Scan with camera')}</Button>
        )}
        {barcodes && (
          <label className="btn btn-ghost">
            {reading ? t('Reading...') : t('Take a photo')}
            <input type="file" accept="image/*" capture="environment" hidden disabled={reading} onChange={fromFile} />
          </label>
        )}
        <label className="btn btn-subtle">
          🖼 {barcodes ? t('Choose a photo') : t('Scan a photo')}
          <input type="file" accept="image/*" hidden onChange={fromFile} />
        </label>
      </div>
      {error && <p className="field-error">{error}</p>}
      <form
        className="row gap-sm"
        onSubmit={(e) => {
          e.preventDefault()
          if (manual.trim()) {
            last.current = { text: null, at: 0 }
            handle(manual.trim())
          }
        }}
      >
        <Field className="grow">
          <Input value={manual} onChange={(e) => setManual(e.target.value)} placeholder={placeholder || t('Or type the code')} />
        </Field>
        <Button type="submit" variant="ghost" busy={busy}>
          {t('Check')}
        </Button>
      </form>
    </div>
  )
}
