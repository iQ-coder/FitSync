import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useNotify } from '../lib/notify'
import { isoWeekday, shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { Card, Loader } from './ui'

/** This week's training days against the goal, and the streak of weeks that reached it. */
export default function WeeklyGoal({ week: loaded, onSaved }) {
  const { t, number, weekday, lang } = usePrefs()
  const { toast } = useNotify()
  const [busy, setBusy] = useState(false)
  const [saved, setSaved] = useState(null) // the server's answer, shown until the page has reloaded its data
  const week = saved?.replaces === loaded ? saved?.week || loaded : loaded

  if (!week) {
    return (
      <Card title={t('Weekly goal')}>
        <Loader />
      </Card>
    )
  }

  const today = todayISO()
  const weekdayToday = isoWeekday(today)
  const left = week.goal - week.done

  const save = async (days) => {
    setBusy(true)
    try {
      const res = await api.put('/workouts/weekly-goal', { days })
      setSaved({ replaces: loaded, week: res.data.data })
      onSaved?.()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card
      title={t('Weekly goal')}
      action={
        <select className="input input-sm goal-select" value={week.goal} disabled={busy} onChange={(e) => save(Number(e.target.value))} aria-label={t('Training days per week')}>
          {[1, 2, 3, 4, 5, 6, 7].map((n) => (
            <option key={n} value={n}>
              {n === 1 ? t('1 day a week') : t('{n} days a week', { n })}
            </option>
          ))}
        </select>
      }
    >
      <ol className="week-days">
        {[1, 2, 3, 4, 5, 6, 7].map((d) => {
          const name = weekday(shiftISO(today, d - weekdayToday))
          const done = week.days.includes(d)
          return (
            <li key={d} className={`${done ? 'done' : ''} ${d === weekdayToday ? 'today' : ''}`}>
              <span className="week-dot" aria-hidden="true">
                {done ? '✓' : ''}
              </span>
              <small aria-hidden="true">{lang === 'ar' ? name.replace(/^ال/, '') : name.slice(0, 3)}</small>
              <span className="sr-only">
                {name}: {done ? t('trained') : t('no workout')}
              </span>
            </li>
          )
        })}
      </ol>
      <p className="m0">
        <strong>{t('{done} of {goal} days', { done: number(week.done), goal: number(week.goal) })}</strong>
        <span className="muted"> · {left > 0 ? (left === 1 ? t('1 more day to reach your goal') : t('{n} more days to reach your goal', { n: number(left) })) : t('Goal reached this week')}</span>
      </p>
      <div className="streak-row">
        <span>
          <small>{t('Streak')}</small>
          <strong>🔥 {number(week.streak_weeks)}</strong>
        </span>
        <span>
          <small>{t('Best streak')}</small>
          <strong>{number(week.best_streak)}</strong>
        </span>
        <p className="muted small m0">{t('Weeks in a row that reached your goal')}</p>
      </div>
    </Card>
  )
}
