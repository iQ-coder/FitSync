
import { useEffect, useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'

const GOAL = 2500

/** Water used to be kept on the device only. Sends those days to the account once. */
async function moveOldDays() {
  const key = `fitsync-water-${localStorage.getItem('fitsync-user-id') || 'guest'}`
  const saved = localStorage.getItem(key)
  if (!saved) return
  let days = []
  try {
    days = Object.entries(JSON.parse(saved)).map(([date, ml]) => ({ date, ml: Number(ml) })).filter((d) => d.ml > 0)
  } catch {
    // Unreadable: nothing to keep.
  }
  if (days.length) await api.post('/water/import', { days })
  localStorage.removeItem(key)
}

/** Water for one day (YYYY-MM-DD), saved in the account. Give it key={date} so each day starts fresh. */
function HydrationTracker({ date }) {
  const { t, number } = usePrefs()
  const { toast } = useNotify()
  const [water, setWater] = useState(null) // null: not loaded yet
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    let current = true
    const load = () =>
      api.get('/water', { params: { date } }).then(
        (res) => current && setWater(res.data.ml),
        () => current && setWater((ml) => ml ?? 0),
      )
    moveOldDays().catch(() => {}).then(load)
    // Coming back to the app: another device may have added some.
    const onShow = () => document.visibilityState === 'visible' && load()
    document.addEventListener('visibilitychange', onShow)
    return () => {
      current = false
      document.removeEventListener('visibilitychange', onShow)
    }
  }, [date])

  const goal = GOAL
  const percentage = Math.min(((water || 0) / goal) * 100, 100)

  const save = async (shown, request) => {
    const before = water
    setWater(shown)
    setBusy(true)
    try {
      const res = await request()
      setWater(res.data.ml)
    } catch (e) {
      setWater(before)
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const addWater = (ml) => save(water + ml, () => api.post('/water', { date, ml }))
  const reset = () => save(0, () => api.delete('/water', { params: { date } }))
  const waiting = busy || water === null

  return (
    <section className="hydration-card">
      <div className="hydration-header">
        <div>
          <h2>{t('Hydration')}</h2>
          <p>{t('Keep your body hydrated throughout the day.')}</p>
        </div>

        <span className="water-icon">💧</span>
      </div>

      <div className="water-total">
        <strong>{water === null ? '…' : number(water)} {t('ml')}</strong>
        <span> / {number(goal)} {t('ml')}</span>
      </div>

      <div className="water-track">
        <div
          className="water-fill"
          style={{ width: `${percentage}%` }}
        />
      </div>

      <p className="water-status">
        {t('{n}% of daily goal', { n: number(percentage) })}
      </p>

      <div className="water-actions">
        <button type="button" disabled={waiting} onClick={() => addWater(250)}>
          +{number(250)} {t('ml')}
        </button>

        <button type="button" disabled={waiting} onClick={() => addWater(500)}>
          +{number(500)} {t('ml')}
        </button>

        <button
          type="button"
          className="water-reset"
          disabled={waiting}
          onClick={reset}
        >
          {t('Reset')}
        </button>
      </div>
    </section>
  )
}

export default HydrationTracker
