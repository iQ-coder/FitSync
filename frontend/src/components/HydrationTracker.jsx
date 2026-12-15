
import { useState, useEffect } from 'react'
import { usePrefs } from '../lib/prefs'

function HydrationTracker() {
  const { t, number } = usePrefs()
  const [water, setWater] = useState(() => {
    try {
      const savedWater = localStorage.getItem('fitsync-water')
      return savedWater !== null ? Number(savedWater) : 1250
    } catch {
      return 1250
    }
  })

  const goal = 2500
  const percentage = Math.min((water / goal) * 100, 100)

  useEffect(() => {
    localStorage.setItem('fitsync-water', String(water))
  }, [water])

  function addWater(amount) {
    setWater((current) => current + amount)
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
          onClick={() => setWater(0)}
        >
          {t('Reset')}
        </button>
      </div>
    </section>
  )
}

export default HydrationTracker
