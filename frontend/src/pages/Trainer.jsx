import { useMemo, useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { todayISO, usePrefs } from '../lib/prefs'
import { Link, navigate, useLocation } from '../lib/router'
import BarChart from '../components/BarChart'
import { ExerciseGuideButton } from '../components/ExerciseGuide'
import { GROUPS, label } from '../components/ExercisePicker'
import LineChart from '../components/LineChart'
import WorkoutCard, { Pager } from '../components/WorkoutCard'
import { setLabel } from '../lib/workout'
import { MusclesCard } from './Workouts'
import {
  Alert, Avatar, Badge, Button, Card, DAYS, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Progress, Select, StatusBadge, Textarea,
} from '../components/ui'

export const GOALS = { muscle_gain: 'Muscle gain', weight_loss: 'Weight loss', general_fitness: 'General fitness' }

export function AddClientModal({ open, onClose, url, title, onAdded, }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  const submit = async () => {
    setBusy(true)
    setError(null)
    try {
      const res = await api.post(url, { email })
      toast(t(res.data.message))
      setEmail('')
      onAdded()
      onClose()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={open} title={title} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t('Send request')}</Button>}>
      <div className="stack">
        <Field label={t("Athlete's email")} hint={t('The athlete gets a request and has to accept it before you can see anything. They need a FitSync account.')}>
          <Input type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
        </Field>
        {error && <Alert tone="error">{t(error)}</Alert>}
      </div>
    </Modal>
  )
}

export function HealthCard({ athlete }) {
  const { t } = usePrefs()
  return (
    <Card>
      <div className="profile-head">
        <Avatar name={athlete.name} src={athlete.photo_url} size={64} />
        <div>
          <h2>{athlete.name}</h2>
          <span className="muted small">{athlete.email}</span>
        </div>
      </div>
      <table className="table">
        <tbody>
          <tr><td className="muted">{t('Goal')}</td><td>{athlete.fitness_goals ? t(GOALS[athlete.fitness_goals]) : '—'}</td></tr>
          <tr><td className="muted">{t('Age')}</td><td>{athlete.age ?? '—'}</td></tr>
          <tr><td className="muted">{t('Gender')}</td><td>{athlete.gender ? t(athlete.gender === 'male' ? 'Male' : 'Female') : '—'}</td></tr>
          <tr><td className="muted">{t('Location')}</td><td>{athlete.location || '—'}</td></tr>
        </tbody>
      </table>
      <div className="health-box">
        <strong>⚕ {t('Medical conditions / injuries')}</strong>
        <p className="m0">{athlete.medical_conditions || t('None reported')}</p>
      </div>
      <Button variant="ghost" onClick={() => navigate(`/messages?user=${athlete.user_id}`)}>
        ✉ {t('Message')}
      </Button>
    </Card>
  )
}

/** Athletes who were asked but have not answered yet. */
export function PendingRequests({ requests, text }) {
  const { t, date } = usePrefs()
  if (!requests?.length) return null
  return (
    <Card title={t('Waiting for an answer')} subtitle={text}>
      <div className="list">
        {requests.map((r) => (
          <div key={r.email} className="row gap-sm wrap">
            <strong>{r.email}</strong>
            <span className="muted small">{t('Asked on {date}', { date: date(r.asked_on) })}</span>
          </div>
        ))}
      </div>
    </Card>
  )
}

export function Trainees() {
  const { t, date, dateTime, number } = usePrefs()
  const { user } = useAuth()
  const { data, loading, error, reload } = useApi('/trainer/trainees')
  const [adding, setAdding] = useState(false)
  const list = data?.data || []
  const approved = user.profile?.certification_status === 'approved'

  return (
    <Page
      eyebrow={t('YOUR ATHLETES')}
      title={t('Trainees')}
      subtitle={t('Athletes who booked you or accepted your request. Open one to see their progress.')}
      actions={<Button onClick={() => setAdding(true)} disabled={!approved}>+ {t('Add trainee')}</Button>}
    >
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="♙" title={t('No trainees yet')} text={t('Athletes appear here after they book a session with you or accept your request.')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Athlete')}</th>
                  <th>{t('Goal')}</th>
                  <th>{t('Active plan')}</th>
                  <th>{t('This week')}</th>
                  <th>{t('Last workout')}</th>
                  <th>{t('7-day adherence')}</th>
                  <th>{t('Weight')}</th>
                  <th>{t('Next session')}</th>
                </tr>
              </thead>
              <tbody>
                {list.map((a) => (
                  <tr key={a.athlete_id} className="clickable" onClick={() => navigate(`/trainees/${a.athlete_id}`)}>
                    <td>
                      <div className="row gap-sm">
                        <Avatar name={a.name} src={a.photo_url} size={30} />
                        <strong>{a.name}</strong>
                      </div>
                    </td>
                    <td>{a.fitness_goals ? t(GOALS[a.fitness_goals]) : '—'}</td>
                    <td>{a.active_plan?.title || <span className="muted">{t('None')}</span>}</td>
                    <td>{a.week ? `${a.week.done}/${a.week.goal}` : '—'}</td>
                    <td className="small">{a.last_workout ? date(a.last_workout) : t('None')}</td>
                    <td style={{ minWidth: 120 }}>
                      {a.adherence_7d !== null ? (
                        <>
                          <Progress value={a.adherence_7d} tone={a.adherence_7d >= 70 ? 'green' : a.adherence_7d >= 40 ? 'yellow' : 'red'} />
                          <span className="small">{a.adherence_7d}%</span>
                        </>
                      ) : (
                        '—'
                      )}
                    </td>
                    <td>{a.latest_weight ? `${number(a.latest_weight, 1)} kg` : '—'}</td>
                    <td className="small">{a.next_session ? dateTime(a.next_session) : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      <PendingRequests requests={data?.requests} text={t('You can see their progress once they accept.')} />
      <AddClientModal
        open={adding}
        onClose={() => setAdding(false)}
        url="/trainer/trainees"
        title={t('Add trainee')}
        onAdded={reload}
      />
    </Page>
  )
}

/** Days against the athlete's own weekly goal, streak and weekly volume. */
function TrainingWeek({ training }) {
  const { t, date, shortDate, number } = usePrefs()
  const week = training.weekly
  return (
    <Card
      title={t('Training')}
      subtitle={`${t('This week: {done} of {goal} days', { done: week.done, goal: week.goal })} · ${t('Streak: {n} weeks', { n: week.streak_weeks })} · ${t('{n} workouts', { n: training.total_workouts })}`}
    >
      <BarChart
        data={training.weeks.map((w) => ({
          label: shortDate(w.week_start),
          value: w.volume_kg,
          tooltip: `${t('Week of {date}', { date: date(w.week_start) })} · ${t('{n} workouts', { n: w.workouts })} · ${number(w.volume_kg)} ${t('kg')}`,
        }))}
        everyNthLabel={4}
        ariaLabel={t('Weight lifted per week (kg)')}
      />
      <p className="muted small m0">{t('Weight lifted per week (kg)')}</p>
    </Card>
  )
}

/** Planned days in the last two weeks with nothing from the plan ticked off. */
function MissedDays({ days, sessions }) {
  const { t, date } = usePrefs()
  if (!days.some((d) => d.scheduled)) return null
  const missed = days.filter((d) => d.scheduled > 0 && d.completed === 0 && d.date < todayISO()).reverse()
  return (
    <Card title={t('Missed days (14 days)')}>
      {missed.length === 0 ? (
        <p className="m0">✓ {t('No planned day was missed.')}</p>
      ) : (
        <ul className="plain-list">
          {missed.map((d) => {
            const other = sessions.find((s) => String(s.session_date).slice(0, 10) === d.date)
            return (
              <li key={d.date} className="row between gap-sm wrap">
                <strong>{date(d.date)}</strong>
                <span className="muted small">
                  {t('Planned exercises: {n}', { n: d.scheduled })}
                  {other ? ` · ${t('did "{name}" instead', { name: other.title || t('Workout') })}` : ''}
                </span>
              </li>
            )
          })}
        </ul>
      )}
    </Card>
  )
}

function TraineeWorkouts({ id }) {
  const { t } = usePrefs()
  const [page, setPage] = useState(1)
  const { data, loading, error, reload } = useApi(`/trainer/trainees/${id}/workouts`, { page })
  const list = data?.data || []
  return (
    <Card title={t('Workouts')} subtitle={t('Open a workout to see every set and leave a comment.')}>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : list.length === 0 ? (
        <p className="muted m0">{t('No workouts logged yet.')}</p>
      ) : (
        <div className="stack">
          {list.map((w) => (
            <WorkoutCard key={w.session_id} workout={w} to={`/trainees/${id}/workouts/${w.session_id}`} />
          ))}
          <Pager meta={data.meta} page={page} onPage={setPage} />
        </div>
      )}
    </Card>
  )
}

const SHORT_LIST = 8

function RecordBoard({ id, records }) {
  const { t, date, number } = usePrefs()
  const [all, setAll] = useState(false)
  if (!records.length) return null
  return (
    <Card title={t('Best sets')} subtitle={t('Open an exercise to see its progress.')}>
      <div className="table-wrap">
        <table className="table">
          <thead>
            <tr>
              <th>{t('Exercise')}</th>
              <th>{t('Best set')}</th>
              <th>{t('Date')}</th>
              <th>{t('Last trained')}</th>
            </tr>
          </thead>
          <tbody>
            {(all ? records : records.slice(0, SHORT_LIST)).map((r) => (
              <tr key={r.exercise_id}>
                <td>
                  <Link to={`/trainees/${id}/exercises/${r.exercise_id}`} className="exercise-name">
                    {t(r.name)}
                  </Link>
                </td>
                <td>
                  <strong>{setLabel(r.best_set, r.tracking, t, number)}</strong>
                </td>
                <td className="small">{date(r.best_date)}</td>
                <td className="small">{date(r.last_date)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {records.length > SHORT_LIST && (
        <Button variant="ghost" size="sm" onClick={() => setAll(!all)}>
          {all ? t('Show less') : t('Show all {n}', { n: records.length })}
        </Button>
      )}
    </Card>
  )
}

export function TraineeDetail({ id }) {
  const { t, date, shortDate, number } = usePrefs()
  const { data, loading, error, reload } = useApi(`/trainer/trainees/${id}`)
  const d = data?.data

  return (
    <Page
      eyebrow={t('TRAINEE')}
      title={d?.athlete.name || ''}
      actions={
        <>
          <Link to="/trainees" className="link-btn">← {t('Trainees')}</Link>
          <Button onClick={() => navigate(`/programs?athlete=${id}`)}>+ {t('New program')}</Button>
        </>
      }
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !d && <Loader />}
      {d && (
        <div className="grid grid-1-2">
          <div className="stack-lg">
            <HealthCard athlete={d.athlete} />
            <MusclesCard stats={d.training} />
          </div>
          <div className="stack-lg">
            <TrainingWeek training={d.training} />
            <MissedDays days={d.daily_completion} sessions={d.workout_sessions} />
            <TraineeWorkouts id={id} />
            <RecordBoard id={id} records={d.records} />
            <Card title={t('Weight')} subtitle={d.goal_weight ? t('Goal: {w} kg', { w: number(d.goal_weight, 1) }) : null}>
              {d.weights.length ? (
                <LineChart
                  data={d.weights.map((w) => ({ label: shortDate(w.date), value: Number(w.weight), tooltip: date(w.date) }))}
                  reference={d.goal_weight}
                  referenceLabel={t('goal')}
                  format={(v) => `${number(v, 1)} kg`}
                  ariaLabel={t('Weight')}
                />
              ) : (
                <p className="muted">{t('No weight entries yet.')}</p>
              )}
            </Card>
            <Card title={t('Exercises completed (14 days)')}>
              {d.daily_completion.length ? (
                <BarChart
                  data={d.daily_completion.map((c) => ({
                    label: shortDate(c.date),
                    value: c.completed,
                    tooltip: `${date(c.date)} · ${t('{done} of {total} done', { done: c.completed, total: c.scheduled })}`,
                  }))}
                  everyNthLabel={4}
                  ariaLabel={t('Exercises completed (14 days)')}
                />
              ) : (
                <p className="muted">{t('No plan yet.')}</p>
              )}
            </Card>
            <Card title={t('Programs')}>
              {d.plans.length === 0 ? (
                <p className="muted">{t('No programs yet.')}</p>
              ) : (
                <table className="table">
                  <thead>
                    <tr>
                      <th>{t('Program')}</th>
                      <th>{t('Dates')}</th>
                      <th>{t('7 days')}</th>
                      <th>{t('30 days')}</th>
                      <th>{t('Status')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {d.plans.map((p) => (
                      <tr key={p.training_plan_id} className="clickable" onClick={() => navigate(`/programs?edit=${p.training_plan_id}`)}>
                        <td><strong>{p.title}</strong></td>
                        <td className="small">{date(p.start_date)} → {date(p.end_date)}</td>
                        <td>{p.adherence_7d ?? '—'}%</td>
                        <td>{p.adherence_30d ?? '—'}%</td>
                        <td><StatusBadge status={p.status} /></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Card>
            {d.measurements.length > 0 && (
              <Card title={t('Body measurements (cm)')}>
                <div className="table-wrap">
                  <table className="table">
                    <thead>
                      <tr>
                        <th>{t('Date')}</th>
                        <th>{t('Chest')}</th>
                        <th>{t('Waist')}</th>
                        <th>{t('Hips')}</th>
                        <th>{t('Arm')}</th>
                        <th>{t('Thigh')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {d.measurements.map((m) => (
                        <tr key={m.date}>
                          <td>{date(m.date)}</td>
                          <td>{m.chest ?? '—'}</td>
                          <td>{m.waist ?? '—'}</td>
                          <td>{m.hips ?? '—'}</td>
                          <td>{m.arm ?? '—'}</td>
                          <td>{m.thigh ?? '—'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </Card>
            )}
          </div>
        </div>
      )}
    </Page>
  )
}

/* ------------------------------------------------------------ program builder */

const blankRow = (day = 1) => ({ key: Math.random(), exercise_id: '', day_of_week: day, sets: 3, reps: 10, rest_seconds: 60, target_weight: '', video_url: '', notes: '' })

function NewExerciseModal({ open, onClose, onCreated }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [form, setForm] = useState({ name: '', muscle_group: '', equipment: '', difficulty: 'beginner', instructions: '', video_url: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const submit = async () => {
    setBusy(true)
    setErrors({})
    try {
      const res = await api.post('/trainer/exercises', { ...form, equipment: form.equipment || null, instructions: form.instructions || null, video_url: form.video_url || null })
      toast(t('Exercise added.'))
      onCreated(res.data.data)
      onClose()
    } catch (e) {
      setErrors(fieldErrors(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={open} title={t('New exercise')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t('Save')}</Button>}>
      <div className="stack">
        <div className="grid grid-2">
          <Field label={t('Name')} error={errors.name}><Input value={form.name} onChange={set('name')} /></Field>
          <Field label={t('Muscle group')} error={errors.muscle_group}>
            <Select value={form.muscle_group} onChange={set('muscle_group')}>
              <option value="">{t('Choose...')}</option>
              {GROUPS.map((g) => <option key={g} value={g}>{t(label(g))}</option>)}
            </Select>
          </Field>
        </div>
        <div className="grid grid-2">
          <Field label={t('Equipment')}><Input value={form.equipment} onChange={set('equipment')} /></Field>
          <Field label={t('Difficulty')}>
            <Select value={form.difficulty} onChange={set('difficulty')}>
              <option value="beginner">{t('Beginner')}</option>
              <option value="intermediate">{t('Intermediate')}</option>
              <option value="advanced">{t('Advanced')}</option>
            </Select>
          </Field>
        </div>
        <Field label={t('Video link')} error={errors.video_url}><Input value={form.video_url} onChange={set('video_url')} placeholder="https://" /></Field>
        <Field label={t('Instructions')}><Textarea value={form.instructions} onChange={set('instructions')} /></Field>
      </div>
    </Modal>
  )
}

/** Picture, steps and video of the chosen exercise; the trainer's own link wins. */
function RowGuide({ ex, video }) {
  if (!ex) return null
  return (
    <div className="builder-guide">
      <ExerciseGuideButton ex={{ ...ex, video_url: video || ex.video_url }} />
    </div>
  )
}

function ProgramBuilder({ plan, athleteId, trainees, onClose, onSaved }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const exercises = useApi('/exercises')
  const [extra, setExtra] = useState([])
  const [newEx, setNewEx] = useState(false)
  const [form, setForm] = useState(() => ({
    athlete_id: plan?.athlete_id || athleteId || '',
    title: plan?.title || '',
    description: plan?.description || '',
    duration_weeks: plan?.duration_weeks || 4,
    difficulty: plan?.difficulty || 'beginner',
    start_date: plan?.start_date || todayISO(),
    status: plan?.status || 'active',
  }))
  const [rows, setRows] = useState(() =>
    plan
      ? plan.exercises.map((e) => ({ ...blankRow(), ...e, key: e.plan_exercise_id, target_weight: e.target_weight ?? '', video_url: e.video_url || '', notes: e.notes || '' }))
      : [blankRow(1)]
  )
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const library = useMemo(() => [...(exercises.data?.data || []), ...extra], [exercises.data, extra])
  const groups = useMemo(
    () => library.reduce((acc, e) => ({ ...acc, [e.muscle_group || 'other']: [...(acc[e.muscle_group || 'other'] || []), e] }), {}),
    [library]
  )

  const setRow = (key, patch) => setRows(rows.map((r) => (r.key === key ? { ...r, ...patch } : r)))
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const submit = async () => {
    setBusy(true)
    setErrors({})
    const payload = {
      title: form.title,
      description: form.description || null,
      duration_weeks: Number(form.duration_weeks),
      difficulty: form.difficulty,
      start_date: form.start_date,
      exercises: rows.map((r) => ({
        ...(r.plan_exercise_id ? { plan_exercise_id: r.plan_exercise_id } : {}),
        exercise_id: Number(r.exercise_id) || null,
        day_of_week: Number(r.day_of_week),
        sets: Number(r.sets),
        reps: Number(r.reps),
        rest_seconds: Number(r.rest_seconds || 0),
        target_weight: r.target_weight === '' ? null : Number(r.target_weight),
        video_url: r.video_url || null,
        notes: r.notes || null,
      })),
    }
    try {
      if (plan) await api.put(`/trainer/plans/${plan.training_plan_id}`, { ...payload, status: form.status })
      else await api.post('/trainer/plans', { ...payload, athlete_id: Number(form.athlete_id) })
      toast(t(plan ? 'Plan updated. The athlete was notified.' : 'Plan saved and published to the athlete.'))
      onSaved()
      onClose()
    } catch (e) {
      setErrors(fieldErrors(e))
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const rowError = (i, field) => errors[`exercises.${i}.${field}`]

  return (
    <Modal open wide title={t(plan ? 'Edit program' : 'New program')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t(plan ? 'Save changes' : 'Publish program')}</Button>}>
      <div className="stack">
        <div className="grid grid-3">
          <Field label={t('Athlete')} error={errors.athlete_id}>
            <Select value={form.athlete_id} onChange={set('athlete_id')} disabled={Boolean(plan)}>
              <option value="">{t('Choose...')}</option>
              {trainees.map((a) => (
                <option key={a.athlete_id} value={a.athlete_id}>{a.name}</option>
              ))}
            </Select>
          </Field>
          <Field label={t('Title')} error={errors.title}>
            <Input value={form.title} onChange={set('title')} placeholder={t('e.g. Strength block 1')} />
          </Field>
          <Field label={t('Difficulty')} error={errors.difficulty}>
            <Select value={form.difficulty} onChange={set('difficulty')}>
              <option value="beginner">{t('Beginner')}</option>
              <option value="intermediate">{t('Intermediate')}</option>
              <option value="advanced">{t('Advanced')}</option>
            </Select>
          </Field>
        </div>
        <div className="grid grid-3">
          <Field label={t('Start date')} error={errors.start_date}>
            <Input type="date" value={form.start_date} onChange={set('start_date')} />
          </Field>
          <Field label={t('Duration (weeks)')} error={errors.duration_weeks}>
            <Input type="number" min="1" max="52" value={form.duration_weeks} onChange={set('duration_weeks')} />
          </Field>
          {plan && (
            <Field label={t('Status')}>
              <Select value={form.status} onChange={set('status')}>
                <option value="active">{t('Active')}</option>
                <option value="completed">{t('Completed')}</option>
                <option value="archived">{t('Archived')}</option>
              </Select>
            </Field>
          )}
        </div>
        <Field label={t('Notes for the athlete')}>
          <Textarea value={form.description} onChange={set('description')} />
        </Field>

        <div className="row between">
          <h4 className="m0">{t('Exercises')}</h4>
          <button type="button" className="link-btn" onClick={() => setNewEx(true)}>+ {t('Create a custom exercise')}</button>
        </div>
        {errors.exercises && <Alert tone="error">{t(errors.exercises)}</Alert>}
        <div className="builder">
          {rows.map((r, i) => (
            <div key={r.key} className="builder-row">
              <RowGuide ex={library.find((e) => e.exercise_id === Number(r.exercise_id))} video={r.video_url} />
              <Field label={t('Day')} error={rowError(i, 'day_of_week')}>
                <Select value={r.day_of_week} onChange={(e) => setRow(r.key, { day_of_week: e.target.value })}>
                  {DAYS.map((d, j) => <option key={d} value={j + 1}>{t(d)}</option>)}
                </Select>
              </Field>
              <Field label={t('Exercise')} error={rowError(i, 'exercise_id')} className="grow-2">
                <Select value={r.exercise_id} onChange={(e) => setRow(r.key, { exercise_id: e.target.value })}>
                  <option value="">{t('Choose...')}</option>
                  {Object.entries(groups).map(([g, list]) => (
                    <optgroup key={g} label={t(label(g))}>
                      {list.map((e) => <option key={e.exercise_id} value={e.exercise_id}>{t(e.name)}</option>)}
                    </optgroup>
                  ))}
                </Select>
              </Field>
              <Field label={t('Sets')} error={rowError(i, 'sets')}>
                <Input type="number" min="1" max="50" value={r.sets} onChange={(e) => setRow(r.key, { sets: e.target.value })} />
              </Field>
              <Field label={t('Reps')} error={rowError(i, 'reps')}>
                <Input type="number" min="1" max="500" value={r.reps} onChange={(e) => setRow(r.key, { reps: e.target.value })} />
              </Field>
              <Field label={t('Rest (s)')}>
                <Input type="number" min="0" max="900" value={r.rest_seconds} onChange={(e) => setRow(r.key, { rest_seconds: e.target.value })} />
              </Field>
              <Field label={t('Weight (kg)')}>
                <Input type="number" min="0" step="0.5" value={r.target_weight} onChange={(e) => setRow(r.key, { target_weight: e.target.value })} />
              </Field>
              <Field label={t('Video link')} error={rowError(i, 'video_url')} className="grow-2">
                <Input value={r.video_url} onChange={(e) => setRow(r.key, { video_url: e.target.value })} placeholder="https://" />
              </Field>
              <Field label={t('Notes')} className="grow-2">
                <Input value={r.notes} onChange={(e) => setRow(r.key, { notes: e.target.value })} />
              </Field>
              <button type="button" className="icon-btn builder-remove" onClick={() => setRows(rows.filter((x) => x.key !== r.key))} disabled={rows.length === 1} aria-label={t('Remove')}>
                ✕
              </button>
            </div>
          ))}
        </div>
        <div>
          <Button variant="ghost" onClick={() => setRows([...rows, blankRow(rows[rows.length - 1]?.day_of_week || 1)])}>
            + {t('Add exercise')}
          </Button>
        </div>
      </div>
      <NewExerciseModal open={newEx} onClose={() => setNewEx(false)} onCreated={(e) => setExtra([...extra, e])} />
    </Modal>
  )
}

export function Programs() {
  const { t, date } = usePrefs()
  const { user } = useAuth()
  const { query } = useLocation()
  const { data, loading, error, reload } = useApi('/trainer/plans')
  const trainees = useApi('/trainer/trainees')
  const [editing, setEditing] = useState(() => (query.get('athlete') ? 'new' : null))
  const plans = data?.data || []
  const editId = Number(query.get('edit'))
  const fromQuery = editId ? plans.find((p) => p.training_plan_id === editId) : null
  const active = editing === 'new' ? null : editing || fromQuery
  const approved = user.profile?.certification_status === 'approved'

  const close = () => {
    setEditing(null)
    if (query.get('edit') || query.get('athlete')) navigate('/programs', { replace: true })
  }

  const archive = async (p) => {
    if (!window.confirm(t('Archive this program?'))) return
    await api.delete(`/trainer/plans/${p.training_plan_id}`)
    reload()
  }

  return (
    <Page
      eyebrow={t('PROGRAM BUILDER')}
      title={t('Training programs')}
      subtitle={t('Build weekly programs with sets, reps, rest and demo videos. Athletes are notified when you publish or change a plan.')}
      actions={<Button onClick={() => setEditing('new')} disabled={!approved}>+ {t('New program')}</Button>}
    >
      {!approved && (
        <Alert tone="warning">
          {t('Your certificate must be approved before you can publish programs.')} <Link to="/verification" className="link-btn">{t('Go to verification')}</Link>
        </Alert>
      )}
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : plans.length === 0 ? (
        <Empty icon="🏋" title={t('No programs yet')} />
      ) : (
        <div className="grid grid-3">
          {plans.map((p) => (
            <Card key={p.training_plan_id} className="program-card">
              <div className="row between">
                <strong>{p.title}</strong>
                <StatusBadge status={p.status} />
              </div>
              <span className="muted small">
                {p.athlete_name} · {date(p.start_date)} → {date(p.end_date)}
              </span>
              <div className="row gap-sm wrap">
                <Badge tone="blue">{t(p.difficulty.charAt(0).toUpperCase() + p.difficulty.slice(1))}</Badge>
                <Badge>{t('{n} exercises', { n: p.exercises.length })}</Badge>
                <Badge>{t('{n} weeks', { n: p.duration_weeks })}</Badge>
              </div>
              <div className="row gap-sm">
                <Button size="sm" variant="ghost" onClick={() => setEditing(p)} disabled={!approved}>{t('Edit')}</Button>
                {p.status !== 'archived' && (
                  <Button size="sm" variant="subtle" onClick={() => archive(p)} disabled={!approved}>{t('Archive')}</Button>
                )}
              </div>
            </Card>
          ))}
        </div>
      )}
      {(editing || fromQuery) && approved && (
        <ProgramBuilder
          key={active?.training_plan_id || 'new'}
          plan={active}
          athleteId={query.get('athlete')}
          trainees={trainees.data?.data || []}
          onClose={close}
          onSaved={reload}
        />
      )}
    </Page>
  )
}
