import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { usePrefs } from '../lib/prefs'
import QrScanner from './QrScanner'
import { Avatar, Button, Modal } from './ui'

/** The trainer scans the QR code on the athlete's phone; that marks them as there. */
export default function SessionCheckIn({ onCheckedIn }) {
  const { t, time } = usePrefs()
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(null)

  const check = async (code) => {
    setBusy(true)
    setResult(null)
    try {
      const res = await api.post('/trainer/check-in', { code })
      setResult(res.data)
      onCheckedIn()
    } catch (e) {
      setResult({ error: errorMessage(e) })
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Button onClick={() => { setResult(null); setOpen(true) }}>⌗ {t('Scan QR')}</Button>
      <Modal open={open} title={t('Scan the athlete’s QR code')} onClose={() => setOpen(false)}>
        <div className="stack">
          <p className="muted m0">{t('The athlete opens My Bookings and presses “Check-in QR”.')}</p>
          <div aria-live="polite">
            {result && (
              <div className={`gate gate-${result.error ? 'denied' : 'granted'}`}>
                {result.error ? (
                  <strong>✕ {t(result.error)}</strong>
                ) : (
                  <>
                    <Avatar name={result.athlete.name} src={result.athlete.photo_url} size={64} />
                    <h2>{result.athlete.name}</h2>
                    <strong>✓ {t(result.message)}</strong>
                    <p className="small">{result.title || t(result.session_type === 'gym_session' ? 'Gym session' : 'Training session')} · {time(result.start_time)}</p>
                  </>
                )}
              </div>
            )}
          </div>
          <QrScanner onScan={check} busy={busy} />
        </div>
      </Modal>
    </>
  )
}
