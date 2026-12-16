import { useEffect, useRef, useState } from 'react'
import { usePrefs } from '../lib/prefs'
import { bookBeeps, nextSet, notifyHidden, vibrate } from '../lib/restTimer'
import { navigate } from '../lib/router'
import { readLiveWorkout, setLabel, updateLiveWorkout, useLiveWorkout } from '../lib/workout'

const SHOW_MS = 12000

/** Runs the rest timer on every page and shows "Rest is over" with the next set. */
export default function RestAlert({ path }) {
  const prefs = usePrefs()
  const { t } = prefs
  const rest = useLiveWorkout()?.rest
  const [alert, setAlert] = useState(null)
  const latest = useRef(prefs)
  useEffect(() => {
    latest.current = prefs
  })

  const endsAt = rest?.ends_at
  const muted = rest?.muted
  useEffect(() => {
    if (!endsAt) return undefined
    const left = endsAt - Date.now()
    const cancelBeeps = bookBeeps(left / 1000)
    const timer = setTimeout(() => {
      const workout = readLiveWorkout()
      if (workout?.rest?.ends_at !== endsAt) return
      updateLiveWorkout((w) => ({ ...w, rest: null }))
      if (left < -60000) return // it ended long ago, while the app was closed

      const { t: tr, number } = latest.current
      const next = nextSet(workout, workout.rest.key)
      const values = next?.set ? ` · ${setLabel(next.set, next.ex.tracking, tr, number)}` : ''
      const text = next ? `${tr(next.ex.name)} · ${tr('Set {n}', { n: number(next.number) })}${values}` : tr('All sets are done. You can finish the workout.')
      setAlert(text)
      vibrate()
      notifyHidden(tr('Rest is over'), text)
    }, Math.max(0, left))
    return () => {
      clearTimeout(timer)
      // After the end the last beeps are still playing: only an unfinished rest is silenced.
      if (endsAt - Date.now() > 50) cancelBeeps()
    }
  }, [endsAt, muted])

  useEffect(() => {
    if (!alert) return undefined
    const timer = setTimeout(() => setAlert(null), SHOW_MS)
    return () => clearTimeout(timer)
  }, [alert])

  if (!alert || endsAt) return null
  return (
    <div className="rest-alert" role="alert">
      <span className="grow">
        <strong>{t('Rest is over')}</strong>
        <span>{alert}</span>
      </span>
      <button
        type="button"
        onClick={() => {
          setAlert(null)
          if (path !== '/workouts/live') navigate('/workouts/live')
        }}
      >
        {path === '/workouts/live' ? t('OK') : t('Open workout')}
      </button>
    </div>
  )
}
