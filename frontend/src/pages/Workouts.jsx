import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi, useInterval } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Link, navigate } from '../lib/router'
import BarChart from '../components/BarChart'
import BodyMap from '../components/BodyMap'
import WeeklyGoal from '../components/WeeklyGoal'
import LineChart from '../components/LineChart'
import ExerciseBlock from '../components/ExerciseBlock'
import { ExerciseGuideButton, ExerciseHowTo } from '../components/ExerciseGuide'
import ExercisePicker, { label } from '../components/ExercisePicker'
import { Button, Card, DAYS, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select, Stat, Textarea } from '../components/ui'
import { exerciseListActions, supersetLetters } from './LiveWorkout'
import {
  clearLiveWorkout,
  clock,
  defaultTitle,
  durationLabel,
  newExercise,
  num,
  setBadges,
  setLabel,
  startLiveWorkout,
  useLiveWorkout,
} from '../lib/workout'
import { plannedReps } from '../lib/weightHint'

// ------------------------------------------------------------------ helpers

/** Exercises from a saved workout or routine, ready to log again. Routine notes are kept; old workout notes are not. */
function fromSaved(exercises, keepNotes = false) {
  return exercises
    .filter((e) => e.exercise_id)
    .map((e) =>
      newExercise(
        e,
        e.sets.map((s) => ({ set_type: s.set_type, weight_kg: s.weight_kg, reps: s.reps, duration_seconds: s.duration_seconds, distance_km: s.distance_km })),
        { rest_seconds: e.rest_seconds ?? 90, superset_group: e.superset_group ?? null, notes: keepNotes ? e.notes || '' : '',
          // A routine plans the reps; an old workout only shows what was done.
          target_reps: keepNotes ? plannedReps(e.sets) : null },
      ),
    )
}

/** Today's exercises from the trainer's plan. Old plans stored time as "reps". */
function fromPlan(items) {
  return items.map((pe) => {
    const tracking = pe.tracking || 'weight_reps'
    const set =
      tracking === 'duration'
        ? { duration_seconds: pe.reps }
        : tracking === 'distance_time'
          ? { duration_seconds: pe.reps * 60 }
          : { reps: pe.reps, weight_kg: pe.target_weight ?? '' }
    return newExercise(pe, Array.from({ length: Math.max(1, pe.sets) }, () => set), {
      plan_exercise_id: pe.plan_exercise_id,
      rest_seconds: pe.rest_seconds ?? 90,
      notes: pe.notes || '',
      target_reps: tracking === 'weight_reps' || tracking === 'reps' ? plannedReps(Array.from({ length: Math.max(1, pe.sets) }, () => set)) : null,
      trainer_weight: Boolean(pe.target_weight), // the trainer picked the weight: no hint
    })
  })
}

/** Starts a workout, asking first if another one is still in progress. */
function useStarter() {
  const live = useLiveWorkout()
  const [pending, setPending] = useState(null)

  const start = (spec) => {
    if (live) {
      setPending(spec)
      return
    }
    startLiveWorkout(spec)
    navigate('/workouts/live')
  }

  const dialog = (t) => (
    <Modal
      open={Boolean(pending)}
      title={t('You have a workout in progress')}
      onClose={() => setPending(null)}
      footer={
        <>
          <Button variant="ghost" onClick={() => navigate('/workouts/live')}>
            {t('Resume it')}
          </Button>
          <Button
            variant="danger"
            onClick={() => {
              clearLiveWorkout()
              startLiveWorkout(pending)
              setPending(null)
              navigate('/workouts/live')
            }}
          >
            {t('Discard it and start new')}
          </Button>
        </>
      }
    >
      <p>{t('Finish or discard it before starting another workout.')}</p>
    </Modal>
  )

  return { live, start, dialog }
}

function WorkoutStats({ label: text, value }) {
  return (
    <span className="workout-stat">
      <small>{text}</small>
      <strong>{value}</strong>
    </span>
  )
}

// ------------------------------------------------------------------ home

export default function Workouts() {
  const { t, number, shortDate, date: fmtDate } = usePrefs()
  const { start, live, dialog } = useStarter()
  const stats = useApi('/workouts/stats')
  const routines = useApi('/routines')
  const plans = useApi('/training-plans')
  const [page, setPage] = useState(1)
  const history = useApi('/workouts', { page })

  const planList = plans.data?.data || []
  const plan = planList.find((p) => p.status === 'active') || null
  const today = useApi(plan ? `/training-plans/${plan.training_plan_id}/day` : null)
  const todayItems = today.data?.data || []

  const s = stats.data?.data

  return (
    <Page eyebrow={t('YOUR TRAINING')} title={t('Workouts')} subtitle={t('Log every set, beat last time, and watch your strength grow.')}>
      {live && <LiveBanner workout={live} />}

      <div className="grid grid-2-1">
        <div className="stack-lg">
          <Card title={t('Quick start')}>
            <Button className="btn-block" onClick={() => start({ title: defaultTitle(t) })}>
              + {t('Start empty workout')}
            </Button>
          </Card>

          {plan && (
            <Card
              title={t("Today's plan from your trainer")}
              subtitle={`${plan.title} · ${t('By {name}', { name: plan.trainer_name })} · ${t('7-day adherence')}: ${plan.adherence_7d ?? '—'}%`}
            >
              <ErrorBox message={today.error} onRetry={today.reload} />
              {today.loading && !today.data ? (
                <Loader />
              ) : !today.data?.in_plan || todayItems.length === 0 ? (
                <p className="muted m0">{t('Rest day: no exercises scheduled for today.')}</p>
              ) : (
                <>
                  <ul className="plain-list">
                    {todayItems.map((e) => (
                      <li key={e.plan_exercise_id} className="row between gap-sm">
                        <span className="row gap-sm">
                          <ExerciseGuideButton ex={e} />
                          <span>
                            {e.log?.is_completed ? '✅ ' : ''}
                            {t(e.name)}
                          </span>
                        </span>
                        <span className="muted small">
                          {e.sets} × {e.reps}
                          {e.target_weight ? ` · ${number(e.target_weight, 2)} ${t('kg')}` : ''}
                        </span>
                      </li>
                    ))}
                  </ul>
                  <Button onClick={() => start({ title: plan.title, training_plan_id: plan.training_plan_id, exercises: fromPlan(todayItems) })}>
                    ▶ {t("Start today's workout")}
                  </Button>
                </>
              )}
              <details>
                <summary className="muted small">{t('Weekly schedule')}</summary>
                <table className="table">
                  <tbody>
                    {DAYS.map((d, i) => {
                      const count = plan.exercises.filter((e) => e.day_of_week === i + 1).length
                      return (
                        <tr key={d}>
                          <td>{t(d)}</td>
                          <td className="end muted">{count ? t('{n} exercises', { n: count }) : t('Rest')}</td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </details>
            </Card>
          )}

          <Card
            title={t('Routines')}
            subtitle={t('Saved workouts you can start in one tap.')}
            action={
              <Link to="/routines/new" className="btn btn-ghost btn-sm">
                + {t('New routine')}
              </Link>
            }
          >
            <ErrorBox message={routines.error} onRetry={routines.reload} />
            {routines.loading && !routines.data ? (
              <Loader />
            ) : (routines.data?.data || []).length === 0 ? (
              <p className="muted m0">{t('No routines yet. Create one, or save a finished workout as a routine.')}</p>
            ) : (
              <div className="routine-grid">
                {routines.data.data.map((r) => (
                  <div key={r.routine_id} className="routine-card">
                    <div className="row between gap-sm">
                      <strong>{r.title}</strong>
                      <Link to={`/routines/${r.routine_id}`} className="muted small" aria-label={t('Edit {name}', { name: r.title })}>
                        ✎ {t('Edit')}
                      </Link>
                    </div>
                    <p className="muted small m0">{r.exercises.map((e) => t(e.name)).join(', ')}</p>
                    <Button size="sm" onClick={() => start({ title: r.title, routine_id: r.routine_id, exercises: fromSaved(r.exercises, true) })}>
                      ▶ {t('Start routine')}
                    </Button>
                  </div>
                ))}
              </div>
            )}
          </Card>

          <Card title={t('History')}>
            <ErrorBox message={history.error} onRetry={history.reload} />
            {history.loading && !history.data ? (
              <Loader />
            ) : (history.data?.data || []).length === 0 ? (
              <Empty icon="🏋" title={t('No workouts logged yet.')} text={t('Your finished workouts will appear here.')} />
            ) : (
              <div className="stack">
                {history.data.data.map((w) => (
                  <Link key={w.session_id} to={`/workouts/${w.session_id}`} className="history-card">
                    <div className="row between gap-sm wrap">
                      <strong>{w.title || w.plan_title || t('Workout')}</strong>
                      <span className="muted small">{fmtDate(w.session_date)}</span>
                    </div>
                    <div className="row gap wrap">
                      <WorkoutStats label={t('Duration')} value={durationLabel(w.duration_seconds, t)} />
                      <WorkoutStats label={t('Volume')} value={`${number(w.volume_kg)} ${t('kg')}`} />
                      <WorkoutStats label={t('Sets')} value={w.sets_count} />
                      {w.records_count > 0 && <WorkoutStats label={t('Records')} value={`🏆 ${w.records_count}`} />}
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
                ))}
                {history.data.meta?.last_page > 1 && (
                  <div className="row between">
                    <Button variant="ghost" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                      ‹ {t('Newer')}
                    </Button>
                    <span className="muted small">
                      {page} / {history.data.meta.last_page}
                    </span>
                    <Button variant="ghost" size="sm" disabled={page >= history.data.meta.last_page} onClick={() => setPage(page + 1)}>
                      {t('Older')} ›
                    </Button>
                  </div>
                )}
              </div>
            )}
          </Card>
        </div>

        <div className="stack-lg">
          <WeeklyGoal week={s?.weekly} onSaved={stats.reload} />
          <Card title={t('Workouts per week')} subtitle={t('Last 12 weeks')}>
            {s ? (
              <BarChart
                data={s.weeks.map((w) => ({
                  label: shortDate(w.week_start),
                  value: w.workouts,
                  tooltip: `${t('Week of {date}', { date: fmtDate(w.week_start) })} · ${t('{n} workouts', { n: w.workouts })} · ${number(w.volume_kg)} ${t('kg')}`,
                }))}
                ariaLabel={t('Workouts per week')}
                everyNthLabel={5}
              />
            ) : (
              <Loader />
            )}
          </Card>
          <MusclesCard stats={s} />
        </div>
      </div>
      {dialog(t)}
    </Page>
  )
}

const PERIODS = [
  ['today', 'Today'],
  ['last', 'Last workout'],
  ['week', '7 days'],
  ['month', '30 days'],
]

function MusclesCard({ stats }) {
  const { t, date: fmtDate } = usePrefs()
  const [picked, setPicked] = useState(null)

  const periods = stats?.muscles
  // Until the user picks one: today if they trained, else the last workout.
  const period = picked || (periods?.today.length ? 'today' : 'last')
  const muscles = periods?.[period] || []
  const last = stats?.last_workout
  const subtitle = {
    today: t('Working sets, today'),
    last: last ? `${last.title || t('Workout')} · ${fmtDate(last.session_date)}` : t('Your last workout'),
    week: t('Working sets, last 7 days'),
    month: t('Working sets, last 30 days'),
  }[period]

  return (
    <Card title={t('Muscles trained')} subtitle={subtitle}>
      <div className="seg seg-fill" role="group" aria-label={t('Period')}>
        {PERIODS.map(([key, text]) => (
          <button key={key} type="button" className={period === key ? 'active' : ''} aria-pressed={period === key} onClick={() => setPicked(key)}>
            {t(text)}
          </button>
        ))}
      </div>
      {!stats ? (
        <Loader />
      ) : (
        <>
          {muscles.length === 0 && (
            <p className="muted m0">{period === 'today' ? t('Nothing logged today yet.') : t('Log a workout to see which muscles you train most.')}</p>
          )}
          <BodyMap key={period} muscles={muscles} />
        </>
      )}
    </Card>
  )
}

/** "Workout in progress" strip, also used in the app layout. */
export function LiveBanner({ workout, compact = false }) {
  const { t } = usePrefs()
  const [now, setNow] = useState(() => Date.now())
  useInterval(() => setNow(Date.now()), 1000)
  const elapsed = (now - new Date(workout.started_at).getTime()) / 1000
  const rest = workout.rest ? Math.ceil((workout.rest.ends_at - now) / 1000) : 0

  return (
    <Link to="/workouts/live" className={`live-banner ${compact ? 'compact' : ''}`}>
      <span className="live-dot" aria-hidden="true" />
      <span className="grow">
        <strong>{t('Workout in progress')}</strong>
        {!compact && <span className="muted small"> · {workout.title}</span>}
      </span>
      <span className="mono">{rest > 0 ? `${t('Rest')} ${clock(Math.min(rest, workout.rest.total))}` : clock(elapsed)}</span>
      <span className="live-resume">{t('Resume')} ›</span>
    </Link>
  )
}

// ------------------------------------------------------------------ detail

export function WorkoutDetail({ id }) {
  const { t, number, dateTime } = usePrefs()
  const { toast } = useNotify()
  const { start, dialog } = useStarter()
  const { data, loading, error, reload } = useApi(`/workouts/${id}`)
  const [editing, setEditing] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [form, setForm] = useState({ title: '', notes: '' })
  const [busy, setBusy] = useState(false)
  const [records] = useState(() => {
    try {
      return JSON.parse(sessionStorage.getItem(`fitsync-records:${id}`) || '[]')
    } catch {
      return []
    }
  })

  const w = data?.data
  const metricText = (r) =>
    ({
      weight: t('Heaviest weight'),
      one_rm: t('Best est. 1RM'),
      volume: t('Best set volume'),
      reps: t('Most reps'),
      duration: t('Longest time'),
      distance: t('Longest distance'),
    })[r.metric]
  const metricValue = (r) =>
    r.metric === 'duration' ? clock(r.value) : r.metric === 'distance' ? t('{n} km', { n: number(r.value, 2) }) : r.metric === 'reps' ? r.value : `${number(r.value, 1)} ${t('kg')}`

  const saveEdit = async () => {
    setBusy(true)
    try {
      await api.patch(`/workouts/${id}`, form)
      setEditing(false)
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      await api.delete(`/workouts/${id}`)
      toast(t('Workout deleted.'))
      navigate('/workouts')
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
      setBusy(false)
    }
  }

  const saveAsRoutine = async () => {
    setBusy(true)
    try {
      const res = await api.post('/routines', {
        title: w.title,
        exercises: w.exercises
          .filter((e) => e.exercise_id)
          .map((e) => ({ exercise_id: e.exercise_id, rest_seconds: e.rest_seconds ?? 90, superset_group: e.superset_group, sets: e.sets })),
      })
      toast(t('Routine saved.'))
      navigate(`/routines/${res.data.data.routine_id}`)
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
      setBusy(false)
    }
  }

  const letters = w ? supersetLetters(w.exercises) : {}

  return (
    <Page
      eyebrow={t('WORKOUT')}
      title={w?.title || ''}
      subtitle={w ? dateTime(w.started_at || w.session_date) : ''}
      actions={
        <Link to="/workouts" className="link-btn">
          ← {t('All workouts')}
        </Link>
      }
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !w && <Loader />}
      {w && (
        <div className="stack-lg">
          <Card>
            <div className="row gap wrap">
              <WorkoutStats label={t('Duration')} value={durationLabel(w.duration_seconds, t)} />
              <WorkoutStats label={t('Volume')} value={`${number(w.volume_kg)} ${t('kg')}`} />
              <WorkoutStats label={t('Sets')} value={w.sets_count} />
              <WorkoutStats label={t('Records')} value={w.records_count ? `🏆 ${w.records_count}` : '0'} />
            </div>
            {w.notes && <p className="m0">{w.notes}</p>}
            <div className="row gap-sm wrap">
              {w.exercises.length > 0 && (
                <>
                  <Button size="sm" onClick={() => start({ title: w.title, exercises: fromSaved(w.exercises) })}>
                    ↻ {t('Repeat workout')}
                  </Button>
                  <Button size="sm" variant="ghost" busy={busy} onClick={saveAsRoutine}>
                    ☆ {t('Save as routine')}
                  </Button>
                </>
              )}
              <Button
                size="sm"
                variant="ghost"
                onClick={() => {
                  setForm({ title: w.title || '', notes: w.notes || '' })
                  setEditing(true)
                }}
              >
                ✎ {t('Edit')}
              </Button>
              <Button size="sm" variant="ghost" className="danger-text" onClick={() => setConfirmDelete(true)}>
                {t('Delete')}
              </Button>
            </div>
          </Card>

          {records.length > 0 && (
            <Card title={`🏆 ${t('New personal records')}`}>
              <ul className="plain-list">
                {records.map((r, i) => (
                  <li key={i} className="row between gap-sm">
                    <span>
                      <strong>{t(r.exercise_name)}</strong> · {metricText(r)}
                    </span>
                    <span>
                      <strong>{metricValue(r)}</strong>
                      {r.previous ? <span className="muted small"> ({t('was {v}', { v: metricValue({ ...r, value: r.previous }) })})</span> : null}
                    </span>
                  </li>
                ))}
              </ul>
            </Card>
          )}

          {w.muscles?.length > 0 && (
            <Card title={t('Muscles trained')}>
              <BodyMap muscles={w.muscles} />
            </Card>
          )}

          {w.exercises.length === 0 && <p className="muted">{t('This workout was logged without exercise details.')}</p>}

          {w.exercises.map((e) => {
            const badges = setBadges(e.sets)
            return (
              <Card key={e.workout_exercise_id}>
                <div className="row between gap-sm wrap">
                  <div className="row gap-sm">
                    <ExerciseGuideButton ex={{ exercise_id: e.exercise_id, name: e.name }} />
                    {e.exercise_id ? (
                      <Link to={`/exercises/${e.exercise_id}`} className="exercise-name">
                        {t(e.name)}
                      </Link>
                    ) : (
                      <strong>{t(e.name)}</strong>
                    )}
                    {e.superset_group && <span className="superset-tag"> {t('Superset {x}', { x: letters[e.superset_group] })}</span>}
                  </div>
                  {e.rest_seconds ? <span className="muted small">⏱ {clock(e.rest_seconds)}</span> : null}
                </div>
                {e.notes && <p className="muted small m0">{e.notes}</p>}
                <table className="table set-summary">
                  <thead>
                    <tr>
                      <th>{t('SET')}</th>
                      <th>{t('WEIGHT & REPS')}</th>
                      <th className="end">{t('Est. 1RM')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {e.sets.map((st, i) => (
                      <tr key={st.set_id} className={`type-${st.set_type}`}>
                        <td>
                          <span className="set-badge">{badges[i]}</span>
                        </td>
                        <td>
                          {setLabel(st, e.tracking, t, number)} {st.is_record && <span title={t('Personal record')}>🏆</span>}
                        </td>
                        <td className="end muted">
                          {e.tracking === 'weight_reps' && num(st.reps) && st.reps <= 12 && st.weight_kg
                            ? `${number(st.reps === 1 ? st.weight_kg : st.weight_kg * (1 + st.reps / 30), 1)} ${t('kg')}`
                            : '—'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </Card>
            )
          })}
        </div>
      )}

      <Modal open={editing} title={t('Edit workout')} onClose={() => setEditing(false)} footer={<Button onClick={saveEdit} busy={busy}>{t('Save')}</Button>}>
        <div className="stack">
          <Field label={t('Workout name')}>
            <Input value={form.title} maxLength={120} onChange={(e) => setForm({ ...form, title: e.target.value })} />
          </Field>
          <Field label={t('Notes')}>
            <Textarea value={form.notes} maxLength={2000} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
          </Field>
        </div>
      </Modal>

      <Modal
        open={confirmDelete}
        title={t('Delete this workout?')}
        onClose={() => setConfirmDelete(false)}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmDelete(false)}>
              {t('Cancel')}
            </Button>
            <Button variant="danger" busy={busy} onClick={remove}>
              {t('Delete')}
            </Button>
          </>
        }
      >
        <p>{t('Its sets and records will be removed from your history.')}</p>
      </Modal>
      {dialog(t)}
    </Page>
  )
}

// ------------------------------------------------------------------ routine editor

export function RoutineEditor({ id }) {
  const { t } = usePrefs()
  const existing = useApi(id ? `/routines/${id}` : null)

  if (id && !existing.data) {
    return (
      <Page eyebrow={t('ROUTINE')} title={t('Edit routine')}>
        <ErrorBox message={existing.error} onRetry={existing.reload} />
        {existing.loading && <Loader />}
      </Page>
    )
  }
  return <RoutineForm key={id || 'new'} id={id} initial={existing.data?.data} />
}

function RoutineForm({ id, initial }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [title, setTitle] = useState(initial?.title || '')
  const [notes, setNotes] = useState(initial?.notes || '')
  const [exercises, setExercises] = useState(() => (initial ? fromSaved(initial.exercises, true) : []))
  const [picker, setPicker] = useState(null)
  const [busy, setBusy] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const actions = exerciseListActions(setExercises)
  const letters = supersetLetters(exercises)

  const pick = (picked) => {
    if (picker?.replaceKey) {
      setExercises(exercises.map((e) => (e.key === picker.replaceKey ? { ...newExercise(picked[0]), key: e.key, rest_seconds: e.rest_seconds, superset_group: e.superset_group } : e)))
    } else {
      setExercises([...exercises, ...picked.map((ex) => newExercise(ex))])
    }
  }

  const save = async () => {
    if (!title.trim()) {
      toast(t('Give the routine a name.'), 'error')
      return
    }
    if (!exercises.length) {
      toast(t('Add at least one exercise.'), 'error')
      return
    }
    const empty = exercises.find((e) => !e.sets.length)
    if (empty) {
      toast(t('{name} has no sets. Add a set or remove the exercise.', { name: t(empty.name) }), 'error')
      return
    }
    setBusy(true)
    const payload = {
      title: title.trim(),
      notes: notes || null,
      exercises: exercises.map((e) => ({
        exercise_id: e.exercise_id,
        rest_seconds: e.rest_seconds,
        superset_group: e.superset_group,
        notes: e.notes || null,
        sets: e.sets.map((s) => ({ set_type: s.set_type, weight_kg: num(s.weight_kg), reps: num(s.reps), duration_seconds: num(s.duration_seconds), distance_km: num(s.distance_km) })),
      })),
    }
    try {
      if (id) await api.put(`/routines/${id}`, payload)
      else await api.post('/routines', payload)
      toast(t('Routine saved.'))
      navigate('/workouts')
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
      setBusy(false)
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      await api.delete(`/routines/${id}`)
      toast(t('Routine deleted.'))
      navigate('/workouts')
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
      setBusy(false)
    }
  }

  return (
    <Page
      eyebrow={t('ROUTINE')}
      title={id ? t('Edit routine') : t('New routine')}
      actions={
        <>
          <Link to="/workouts" className="link-btn">
            {t('Cancel')}
          </Link>
          <Button onClick={save} busy={busy}>
            {t('Save routine')}
          </Button>
        </>
      }
    >
      <div className="stack-lg routine-editor">
        <Card>
          <Field label={t('Routine name')}>
            <Input value={title} maxLength={120} onChange={(e) => setTitle(e.target.value)} placeholder={t('e.g. Push day')} />
          </Field>
          <Field label={t('Notes')}>
            <Textarea value={notes} maxLength={2000} onChange={(e) => setNotes(e.target.value)} />
          </Field>
        </Card>

        {exercises.length === 0 && <Empty icon="➕" title={t('No exercises yet')} text={t('Add the exercises and the sets you plan to do.')} />}
        {exercises.map((ex, i) => (
          <ExerciseBlock
            key={ex.key}
            mode="routine"
            ex={ex}
            index={i}
            count={exercises.length}
            supersetLabel={ex.superset_group ? letters[ex.superset_group] : null}
            onChange={(next) => actions.change(ex.key, next)}
            onRemove={() => actions.remove(ex.key)}
            onMove={(dir) => actions.move(i, dir)}
            onReplace={() => setPicker({ replaceKey: ex.key })}
            onToggleSuperset={() => actions.toggleSuperset(i)}
          />
        ))}

        <div className="live-actions">
          <Button onClick={() => setPicker({ replaceKey: null })}>+ {t('Add exercises')}</Button>
          {id && (
            <Button variant="ghost" className="danger-text" onClick={() => setConfirmDelete(true)}>
              {t('Delete routine')}
            </Button>
          )}
        </div>
      </div>

      <ExercisePicker open={Boolean(picker)} single={Boolean(picker?.replaceKey)} onClose={() => setPicker(null)} onPick={pick} />
      <Modal
        open={confirmDelete}
        title={t('Delete this routine?')}
        onClose={() => setConfirmDelete(false)}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmDelete(false)}>
              {t('Cancel')}
            </Button>
            <Button variant="danger" busy={busy} onClick={remove}>
              {t('Delete')}
            </Button>
          </>
        }
      >
        <p>{t('Workouts you already logged with it are kept.')}</p>
      </Modal>
    </Page>
  )
}

// ------------------------------------------------------------------ exercise history

const CHART_METRICS = {
  weight_reps: [
    ['one_rm', 'Best est. 1RM'],
    ['weight', 'Heaviest weight'],
    ['session_volume', 'Workout volume'],
  ],
  reps: [['reps', 'Most reps']],
  duration: [['duration', 'Longest time']],
  distance_time: [['distance', 'Longest distance']],
}

export function ExerciseHistory({ id }) {
  const { t, number, date: fmtDate, shortDate } = usePrefs()
  const { data, loading, error, reload } = useApi(`/exercises/${id}/history`)
  const [metric, setMetric] = useState(null)

  const h = data?.data
  const tracking = h?.exercise.tracking || 'weight_reps'
  const metrics = CHART_METRICS[tracking]
  const active = metric && metrics.some(([m]) => m === metric) ? metric : metrics[0][0]
  const fmt = (m, v) =>
    m === 'duration' ? clock(v) : m === 'distance' ? t('{n} km', { n: number(v, 2) }) : m === 'reps' ? number(v) : `${number(v, 1)} ${t('kg')}`
  const r = h?.records

  return (
    <Page
      eyebrow={h ? t(label(h.exercise.muscle_group)) : t('EXERCISE')}
      title={h ? t(h.exercise.name) : ''}
      subtitle={h?.exercise.equipment ? t(label(h.exercise.equipment)) : ''}
      actions={
        <Link to="/workouts" className="link-btn">
          ← {t('Workouts')}
        </Link>
      }
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !h && <Loader />}
      {h && (
        <div className="stack-lg">
          <Card title={t('How to do it')}>
            <ExerciseHowTo ex={h.exercise} />
          </Card>
          {!r ? (
            <Empty icon="📈" title={t('No history yet')} text={t('Log this exercise in a workout to see your records and progress.')} />
          ) : (
            <>
              <div className="grid grid-4">
                {tracking === 'weight_reps' && (
                  <>
                    <Stat label={t('Heaviest weight')} value={fmt('weight', r.weight)} />
                    <Stat label={t('Best est. 1RM')} value={fmt('one_rm', r.one_rm)} />
                    <Stat label={t('Best set volume')} value={fmt('volume', r.volume)} />
                  </>
                )}
                {tracking === 'reps' && <Stat label={t('Most reps')} value={fmt('reps', r.reps)} />}
                {tracking === 'duration' && <Stat label={t('Longest time')} value={fmt('duration', r.duration)} />}
                {tracking === 'distance_time' && <Stat label={t('Longest distance')} value={fmt('distance', r.distance)} />}
                <Stat label={t('Best set')} value={setLabel(r.best_set, tracking, t, number)} hint={t('{n} sets logged', { n: r.total_sets })} />
              </div>

              <Card
                title={t('Progress')}
                action={
                  metrics.length > 1 && (
                    <Select value={active} onChange={(e) => setMetric(e.target.value)} aria-label={t('Chart')} style={{ width: 'auto' }}>
                      {metrics.map(([m, text]) => (
                        <option key={m} value={m}>
                          {t(text)}
                        </option>
                      ))}
                    </Select>
                  )
                }
              >
                {h.chart.length < 2 ? (
                  <p className="muted m0">{t('Log this exercise in at least two workouts to see a trend.')}</p>
                ) : (
                  <LineChart
                    data={h.chart.map((p) => ({ label: shortDate(p.date), value: p[active], tooltip: `${fmtDate(p.date)} · ${fmt(active, p[active])}` }))}
                    format={(v) => fmt(active, v)}
                    ariaLabel={t(metrics.find(([m]) => m === active)[1])}
                  />
                )}
              </Card>
            </>
          )}

          {h.sessions.length > 0 && (
            <Card title={t('History')}>
              <div className="stack">
                {h.sessions.map((s) => {
                  const badges = setBadges(s.sets)
                  return (
                    <Link key={s.session_id} to={`/workouts/${s.session_id}`} className="history-card">
                      <div className="row between gap-sm">
                        <strong>{s.title}</strong>
                        <span className="muted small">{fmtDate(s.date)}</span>
                      </div>
                      <ul className="plain-list small">
                        {s.sets.map((st, i) => (
                          <li key={st.set_id} className={`type-${st.set_type}`}>
                            <span className="set-badge">{badges[i]}</span> {setLabel(st, tracking, t, number)} {st.is_record ? '🏆' : ''}
                          </li>
                        ))}
                      </ul>
                    </Link>
                  )
                })}
              </div>
            </Card>
          )}

        </div>
      )}
    </Page>
  )
}
