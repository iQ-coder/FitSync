import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { durationLabel } from '../lib/workout'
import { Button } from './ui'

export function WorkoutStats({ label: text, value }) {
  return (
    <span className="workout-stat">
      <small>{text}</small>
      <strong>{value}</strong>
    </span>
  )
}

/** One workout in a history list. */
export default function WorkoutCard({ workout: w, to }) {
  const { t, number, date } = usePrefs()
  return (
    <Link to={to} className="history-card">
      <div className="row between gap-sm wrap">
        <strong>{w.title || w.plan_title || t('Workout')}</strong>
        <span className="muted small">{date(w.session_date)}</span>
      </div>
      <div className="row gap wrap">
        <WorkoutStats label={t('Duration')} value={durationLabel(w.duration_seconds, t)} />
        <WorkoutStats label={t('Volume')} value={`${number(w.volume_kg)} ${t('kg')}`} />
        <WorkoutStats label={t('Sets')} value={w.sets_count} />
        {w.records_count > 0 && <WorkoutStats label={t('Records')} value={`🏆 ${w.records_count}`} />}
        {w.comments_count > 0 && <WorkoutStats label={t('Comments')} value={`💬 ${w.comments_count}`} />}
      </div>
      {w.exercises.length > 0 && (
        <ul className="plain-list small">
          {w.exercises.slice(0, 4).map((e, i) => (
            <li key={i}>
              <span className="muted">{e.sets_count} ×</span> {t(e.name)}
            </li>
          ))}
          {w.exercises.length > 4 && <li className="muted">{t('+{n} more', { n: w.exercises.length - 4 })}</li>}
        </ul>
      )}
    </Link>
  )
}

export function Pager({ meta, page, onPage }) {
  const { t } = usePrefs()
  if (!(meta?.last_page > 1)) return null
  return (
    <div className="row between">
      <Button variant="ghost" size="sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        ‹ {t('Newer')}
      </Button>
      <span className="muted small">
        {page} / {meta.last_page}
      </span>
      <Button variant="ghost" size="sm" disabled={page >= meta.last_page} onClick={() => onPage(page + 1)}>
        {t('Older')} ›
      </Button>
    </div>
  )
}
