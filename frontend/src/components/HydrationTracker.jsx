
import { useState } from 'react'
import { usePrefs } from '../lib/prefs'

const GOAL = 2500
const KEEP_DAYS = 30

// Water is kept on this device, separately for each account and each day.
const storageKey = () => `fitsync-water-${localStorage.getItem('fitsync-user-id') || 'guest'}`

function readDays() {
  try {
    const days = JSON.parse(localStorage.getItem(storageKey()))
    return days && typeof days === 'object' ? days : {}
  } catch {
    return {}
  }
}

function saveDay(date, ml) {
  try {
    const days = Object.entries({ ...readDays(), [date]: ml }).sort().slice(-KEEP_DAYS)
    localStorage.setItem(storageKey(), JSON.stringify(Object.fromEntries(days)))
    localStorage.removeItem('fitsync-water') // the old single counter that never reset
  } catch {
    // Storage is full or blocked: the counter still works until the page closes.
  }
}

/** Water for one day (YYYY-MM-DD). Give it key={date} so each day starts from its own value. */
function HydrationTracker({ date }) {
  const { t, number } = usePrefs()
  const [water, setWater] = useState(() => Number(readDays()[date]) || 0)

  const goal = GOAL
  const percentage = Math.min((water / goal) * 100, 100)

  function change(ml) {
    setWater(ml)
    saveDay(date, ml)
  }

  function addWater(amount) {
    change(water + amount)
  }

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
        <strong>{number(water)} {t('ml')}</strong>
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
        <button type="button" onClick={() => addWater(250)}>
          +{number(250)} {t('ml')}
        </button>

        <button type="button" onClick={() => addWater(500)}>
          +{number(500)} {t('ml')}
        </button>

        <button
          type="button"
          className="water-reset"
          onClick={() => change(0)}
        >
          {t('Reset')}
        </button>
      </div>
    </section>
  )
}

export default HydrationTracker
