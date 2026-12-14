import { useEffect, useId, useRef, useState } from 'react'
import { Html5Qrcode } from 'html5-qrcode'
import { usePrefs } from '../lib/prefs'
import { Button, Field, Input } from './ui'

/**
 * Camera QR scanner with two fallbacks: scanning a photo of the code and
 * typing the code by hand. Calls onScan(text) once per distinct code.
 */
export default function QrScanner({ onScan, busy, placeholder, continuous = false }) {
  const { t } = usePrefs()
  const id = `qr-${useId().replace(/:/g, '')}`
  const scanner = useRef(null)
  const last = useRef({ text: null, at: 0 })
  const [running, setRunning] = useState(false)
  const [error, setError] = useState(null)
  const [manual, setManual] = useState('')
  const onScanRef = useRef(onScan)
  onScanRef.current = onScan

  const handle = (text) => {
    const now = Date.now()
    // Ignore the same code read again within 4 seconds.
    if (last.current.text === text && now - last.current.at < 4000) return
    last.current = { text, at: now }
    onScanRef.current(text)
  }

  const stop = async () => {
    try {
      if (scanner.current?.isScanning) await scanner.current.stop()
    } catch {
      // Already stopped.
    }
    setRunning(false)
  }

  const start = async () => {
    setError(null)
    try {
      scanner.current ||= new Html5Qrcode(id, { verbose: false })
      await scanner.current.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 230, height: 230 } },
        (text) => {
          handle(text)
          if (!continuous) stop()
        },
        () => {}
      )
      setRunning(true)
    } catch {
      setError(t('Camera is not available. Allow camera access, upload a photo of the code, or type it below.'))
      setRunning(false)
    }
  }

  useEffect(
    () => () => {
      if (scanner.current?.isScanning) scanner.current.stop().catch(() => {})
    },
    []
  )

  const fromFile = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    setError(null)
    try {
      await stop()
      scanner.current ||= new Html5Qrcode(id, { verbose: false })
      const text = await scanner.current.scanFile(file, false)
      handle(text)
    } catch {
      setError(t('No QR code was found in this image.'))
    }
  }

  return (
    <div className="scanner">
      <div id={id} className={`scanner-view ${running ? 'on' : ''}`} />
      {!running && <div className="scanner-placeholder">⌗</div>}
      <div className="row gap-sm wrap center-row">
        {running ? (
          <Button variant="ghost" onClick={stop}>
            {t('Stop camera')}
          </Button>
        ) : (
          <Button onClick={start}>📷 {t('Scan with camera')}</Button>
        )}
        <label className="btn btn-subtle">
          🖼 {t('Scan a photo')}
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
