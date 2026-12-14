import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import BarChart from '../components/BarChart'
import { Badge, Button, Card, DAYS, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select, StatusBadge, Textarea } from '../components/ui'

function ExerciseRow({ ex, date, onSaved }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [weight, setWeight] = useState(ex.log?.actual_weight ?? '')
  const [busy, setBusy] = useState(false)
  const done = Boolean(ex.log?.is_completed)

  const save = async (isCompleted) => {
    setBusy(true)
    try {
      await api.post('/training-logs', {
        plan_exercise_id: ex.plan_exercise_id,
        completed_date: date,
        is_completed: isCompleted,
        actual_weight: weight === '' ? null : Number(weight),
      })
      onSaved()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className={`exercise ${done ? 'done' : ''}`}>
      <button type="button" className={`check ${done ? 'on' : ''}`} onClick={() => save(!done)} disabled={busy} aria-label={t('Mark as done')}>
        {done ? '✓' : ''}
      </button>
      <div className="grow">
        <div className="row gap-sm wrap">
          <strong>{ex.name}</strong>
          {ex.muscle_group && <Badge>{t(ex.muscle_group)}</Badge>}
        </div>
        <div className="muted small">
          {t('{sets} sets × {reps} reps', { sets: ex.sets, reps: ex.reps })}
          {ex.rest_seconds ? ` · ${t('rest {s}s', { s: ex.rest_seconds })}` : ''}
          {ex.target_weight ? ` · ${t('target {w} kg', { w: ex.target_weight })}` : ''}
        </div>
        {ex.notes && <div className="small">📝 {ex.notes}</div>}
        {ex.instructions && <details className="small"><summary>{t('How to')}</summary>{ex.instructions}</details>}
      </div>
      <div className="exercise-side">
        <Input
          type="number"
          min="0"
          step="0.5"
          value={weight}
          onChange={(e) => setWeight(e.target.value)}
          onBlur={() => done && String(weight) !== String(ex.log?.actual_weight ?? '') && save(true)}
          placeholder={t('kg used')}
          className="input input-sm"
        />
        {ex.video_url && (
          <a href={ex.video_url} target="_blank" rel="noreferrer" className="link-btn small">
            ▶ {t('Video')}
          </a>
        )}
      </div>
    </div>
  )
}

function LogSessionModal({ open, onClose, plans, onSaved }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [form, setForm] = useState({ training_plan_id: '', session_date: todayISO(), duration_minutes: 45, status: 'completed', notes: '' })
  const [busy, setBusy] = useState(false)

  const submit = async () => {
    setBusy(true)
    try {
      await api.post('/workout-sessions', { ...form, training_plan_id: form.training_plan_id || null, duration_minutes: Number(form.duration_minutes) })
      toast(t('Workout logged.'))
      onSaved()
      onClose()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={open} title={t('Log a workout')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t('Save')}</Button>}>
      <div className="stack">
        <Field label={t('Plan (optional)')}>
          <Select value={form.training_plan_id} onChange={(e) => setForm({ ...form, training_plan_id: e.target.value })}>
            <option value="">{t('Free workout')}</option>
            {plans.map((p) => (
              <option key={p.training_plan_id} value={p.training_plan_id}>
                {p.title}
              </option>
            ))}
          </Select>
        </Field>
        <div className="grid grid-2">
          <Field label={t('Date')}>
            <Input type="date" max={todayISO()} value={form.session_date} onChange={(e) => setForm({ ...form, session_date: e.target.value })} />
          </Field>
          <Field label={t('Duration (minutes)')}>
            <Input type="number" min="1" max="600" value={form.duration_minutes} onChange={(e) => setForm({ ...form, duration_minutes: e.target.value })} />
          </Field>
        </div>
        <Field label={t('Status')}>
          <Select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
            <option value="completed">{t('Completed')}</option>
            <option value="skipped">{t('Skipped')}</option>
          </Select>
        </Field>
        <Field label={t('Notes')}>
          <Textarea value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} />
        </Field>
      </div>
    </Modal>
  )
}

export default function Workouts() {
  const { t, date: fmtDate, shortDate, weekday } = usePrefs()
  const plans = useApi('/training-plans')
  const sessions = useApi('/workout-sessions')
  const [planId, setPlanId] = useState(null)
  const [date, setDate] = useState(todayISO())
  const [logOpen, setLogOpen] = useState(false)

  const list = plans.data?.data || []
  const plan = list.find((p) => p.training_plan_id === planId) || list.find((p) => p.status === 'active') || list[0]
  const day = useApi(plan ? `/training-plans/${plan.training_plan_id}/day` : null, { date })

  const exercises = day.data?.data || []
  const doneCount = exercises.filter((e) => e.log?.is_completed).length

  return (
    <Page
      eyebrow={t('YOUR TRAINING')}
      title={t('Workouts')}
      subtitle={t('Follow the program your trainer built and tick off each exercise.')}
      actions={<Button variant="ghost" onClick={() => setLogOpen(true)}>+ {t('Log a workout')}</Button>}
    >
      <ErrorBox message={plans.error} onRetry={plans.reload} />
      {plans.loading && !plans.data && <Loader />}

      {plans.data && list.length === 0 && (
        <Empty
          icon="🏋"
          title={t('No training plan yet')}
          text={t('Book a trainer; they will build a personal program for you.')}
          action={<Link to="/discover?type=trainers"><Button>{t('Find a trainer')}</Button></Link>}
        />
      )}

      {plan && (
        <div className="stack-lg">
          <Card>
            <div className="row between wrap gap">
              <div>
                <div className="row gap-sm wrap">
                  <h3 className="m0">{plan.title}</h3>
                  <StatusBadge status={plan.status} />
                  <Badge tone="blue">{t(plan.difficulty.charAt(0).toUpperCase() + plan.difficulty.slice(1))}</Badge>
                </div>
                <p className="muted small m0">
                  {t('By {name}', { name: plan.trainer_name })} · {fmtDate(plan.start_date)} → {fmtDate(plan.end_date)} · {t('7-day adherence')}:{' '}
                  <strong>{plan.adherence_7d ?? '—'}%</strong>
                </p>
                {plan.description && <p className="small">{plan.description}</p>}
              </div>
              {list.length > 1 && (
                <Select value={plan.training_plan_id} onChange={(e) => setPlanId(Number(e.target.value))} className="input w-auto">
                  {list.map((p) => (
                    <option key={p.training_plan_id} value={p.training_plan_id}>
                      {p.title}
                    </option>
                  ))}
                </Select>
              )}
            </div>
          </Card>

          <div className="grid grid-2-1">
            <Card
              title={`${weekday(date)} · ${fmtDate(date)}`}
              subtitle={exercises.length ? t('{done} of {total} done', { done: doneCount, total: exercises.length }) : null}
              action={
                <div className="date-nav">
                  <button type="button" onClick={() => setDate(shiftISO(date, -1))}>‹</button>
                  <button type="button" onClick={() => setDate(todayISO())}>{t('Today')}</button>
                  <button type="button" onClick={() => setDate(shiftISO(date, 1))} disabled={date >= todayISO()}>›</button>
                </div>
              }
            >
              <ErrorBox message={day.error} onRetry={day.reload} />
              {day.loading && !day.data ? (
                <Loader />
              ) : !day.data?.in_plan ? (
                <Empty icon="📅" title={t('Outside the plan dates')} />
              ) : exercises.length === 0 ? (
                <Empty icon="☕" title={t('Rest day')} text={t('No exercises scheduled for this day.')} />
              ) : (
                <div className="list">
                  {exercises.map((ex) => (
                    <ExerciseRow key={`${ex.plan_exercise_id}-${date}`} ex={ex} date={date} onSaved={() => { day.reload(); plans.reload() }} />
                  ))}
                </div>
              )}
            </Card>

            <div className="stack-lg">
              <Card title={t('Last 14 days')} subtitle={t('Completed exercises per day')}>
                <BarChart
                  data={(day.data?.daily_completion || []).map((d) => ({
                    label: shortDate(d.date),
                    value: d.completed,
                    tooltip: `${fmtDate(d.date)} · ${t('{done} of {total} done', { done: d.completed, total: d.scheduled })}`,
                  }))}
                  ariaLabel={t('Completed exercises per day')}
                  everyNthLabel={4}
                />
              </Card>
              <Card title={t('Weekly schedule')}>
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
              </Card>
            </div>
          </div>
        </div>
      )}

      <Card title={t('Workout history')}>
        {(sessions.data?.data || []).length === 0 ? (
          <p className="muted">{t('No workouts logged yet.')}</p>
        ) : (
          <table className="table">
            <thead>
              <tr>
                <th>{t('Date')}</th>
                <th>{t('Plan')}</th>
                <th>{t('Duration')}</th>
                <th>{t('Status')}</th>
              </tr>
            </thead>
            <tbody>
              {sessions.data.data.map((s) => (
                <tr key={s.session_id}>
                  <td>{fmtDate(s.session_date)}</td>
                  <td>{s.plan?.title || t('Free workout')}</td>
                  <td>{t('{n} min', { n: s.duration_minutes })}</td>
                  <td><StatusBadge status={s.status} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>

      <LogSessionModal open={logOpen} onClose={() => setLogOpen(false)} plans={list} onSaved={sessions.reload} />
    </Page>
  )
}
