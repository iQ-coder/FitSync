import { useEffect, useState } from 'react'
import { QRCodeSVG } from 'qrcode.react'
import api from '../services/api'
import { usePrefs } from '../lib/prefs'

/** The athlete's rotating QR (use case "Scan QR & Check-in"), for the gym door and for trainers. hint: text with {s} seconds left. */
export default function CheckInQr({ hint }) {
  const { t } = usePrefs()
  const [code, setCode] = useState(null)
  const [left, setLeft] = useState(0)
  const [error, setError] = useState(null)

  useEffect(() => {
    let timer
    let tick
    let cancelled = false

    const load = async () => {
      try {
        const res = await api.get('/check-in-code')
        if (cancelled) return
        if (res.fromCache) {
          setError(t('You are offline. The QR code needs a connection to refresh.'))
          setCode(null)
          timer = setTimeout(load, 5000)
          return
        }
        setError(null)
        setCode(res.data.code)
        setLeft(res.data.expires_in)
        timer = setTimeout(load, Math.max(1, res.data.expires_in) * 1000)
      } catch {
        if (cancelled) return
        setError(t('Could not load your code.'))
        timer = setTimeout(load, 5000)
      }
    }

    load()
    tick = setInterval(() => setLeft((s) => Math.max(0, s - 1)), 1000)
    return () => {
      cancelled = true
      clearTimeout(timer)
      clearInterval(tick)
    }
  }, [t])

  return (
    <div className="qr-box">
      {code ? (
        <div className="qr-frame">
          <QRCodeSVG value={code} size={220} marginSize={2} bgColor="#ffffff" fgColor="#0b0b0d" />
        </div>
      ) : (
        <div className="qr-frame qr-empty">{error ? '⚠' : <span className="spinner" />}</div>
      )}
      {error ? <p className="field-error">{error}</p> : <p className="muted small">{t(hint, { s: left })}</p>}
    </div>
  )
}
