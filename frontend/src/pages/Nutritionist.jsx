import { useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { todayISO, usePrefs } from '../lib/prefs'
import { Link, navigate, useLocation } from '../lib/router'
import BarChart from '../components/BarChart'
import LineChart from '../components/LineChart'
import { PlanView } from './Nutrition'
import { AddClientModal, GOALS, HealthCard, PendingRequests } from './Trainer'
import { Alert, Avatar, Button, Card, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select, Textarea } from '../components/ui'

export function Clients() {
  const { t, date, dateTime } = usePrefs()
  const { user } = useAuth()
  const { data, loading, error, reload } = useApi('/nutritionist/clients')
  const [adding, setAdding] = useState(false)
  const list = data?.data || []
  const approved = user.profile?.certification_status === 'approved'

  return (
    <Page
      eyebrow={t('YOUR CLIENTS')}
      title={t('Clients')}
      subtitle={t('Health data, food diaries and plan adherence of your clients.')}
      actions={<Button onClick={() => setAdding(true)} disabled={!approved}>+ {t('Add client')}</Button>}
    >
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="♙" title={t('No clients yet')} text={t('Athletes appear here after they book a consultation with you or accept your request.')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Client')}</th>
                  <th>{t('Goal')}</th>
                  <th>{t('Active plan')}</th>
                  <th>{t('Next consultation')}</th>
                </tr>
              </thead>
              <tbody>
                {list.map((a) => (
                  <tr key={a.athlete_id} className="clickable" onClick={() => navigate(`/clients/${a.athlete_id}`)}>
                    <td>
                      <div className="row gap-sm">
                        <Avatar name={a.name} src={a.photo_url} size={30} />
                        <strong>{a.name}</strong>
                      </div>
                    </td>
                    <td>{a.fitness_goals ? t(GOALS[a.fitness_goals]) : '—'}</td>
                    <td>{a.active_plan ? `${a.active_plan.title} (${t('until {d}', { d: date(a.active_plan.end_date) })})` : <span className="muted">{t('None')}</span>}</td>
                    <td className="small">{a.next_session ? dateTime(a.next_session) : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      <PendingRequests requests={data?.requests} text={t('You can see their health data and meals once they accept.')} />
      <AddClientModal open={adding} onClose={() => setAdding(false)} url="/nutritionist/clients" title={t('Add client')} onAdded={reload} />
    </Page>
  )
}

export function ClientDetail({ id }) {
  const { t, date, shortDate, number, dateTime } = usePrefs()
  const { data, loading, error, reload } = useApi(`/nutritionist/clients/${id}`)
  const d = data?.data

  const daysWithTarget = d?.daily_intake.filter((x) => x.target_calories) || []
  const onTarget = daysWithTarget.filter((x) => x.calories >= x.target_calories * 0.9 && x.calories <= x.target_calories * 1.1).length

  return (
    <Page
      eyebrow={t('CLIENT')}
      title={d?.athlete.name || ''}
      actions={
        <>
          <Link to="/clients" className="link-btn">← {t('Clients')}</Link>
          <Button onClick={() => navigate(`/diet-plans?athlete=${id}`)}>+ {t('New diet plan')}</Button>
        </>
      }
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !d && <Loader />}
      {d && (
        <div className="grid grid-1-2">
          <div className="stack-lg">
            <HealthCard athlete={d.athlete} />
            <Card title={t('Plan adherence (14 days)')}>
              {daysWithTarget.length ? (
                <p>
                  {t('{n} of {total} days within ±10% of the calorie target.', { n: onTarget, total: daysWithTarget.length })}
                </p>
              ) : (
                <p className="muted">{t('No active plan in this period.')}</p>
              )}
            </Card>
          </div>
          <div className="stack-lg">
            <Card title={t('Calories per day (14 days)')}>
              <BarChart
                data={d.daily_intake.map((x) => ({
                  label: shortDate(x.date),
                  value: x.calories,
                  tooltip: `${date(x.date)} · ${t('{n} meals', { n: x.meals })}${x.target_calories ? ` · ${t('target {n}', { n: number(x.target_calories) })}` : ''}`,
                }))}
                format={(v) => `${number(v)} kcal`}
                everyNthLabel={4}
                ariaLabel={t('Calories per day (14 days)')}
              />
            </Card>
            {d.weights.length > 0 && (
              <Card title={t('Weight')}>
                <LineChart
                  data={d.weights.map((w) => ({ label: shortDate(w.date), value: Number(w.weight), tooltip: date(w.date) }))}
                  format={(v) => `${number(v, 1)} kg`}
                  ariaLabel={t('Weight')}
                />
              </Card>
            )}
            <Card title={t('Recent food log')}>
              {d.recent_logs.length === 0 ? (
                <p className="muted">{t('No meals logged in the last 14 days.')}</p>
              ) : (
                <div className="table-wrap">
                  <table className="table">
                    <thead>
                      <tr>
                        <th>{t('When')}</th>
                        <th>{t('Food')}</th>
                        <th className="end">kcal</th>
                        <th className="end">{t('Protein')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {d.recent_logs.map((l) => (
                        <tr key={l.meal_log_id}>
                          <td className="small">{dateTime(l.consumed_at)}</td>
                          <td>{l.name} <span className="muted small">{l.serving || ''}</span></td>
                          <td className="end">{number(l.calories)}</td>
                          <td className="end">{number(l.protein_g, 1)} g</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </Card>
            {d.plans.map((p) => (
              <div key={p.nutrition_plan_id}>
                <PlanView plan={p} />
                <Button size="sm" variant="ghost" onClick={() => navigate(`/diet-plans?edit=${p.nutrition_plan_id}`)}>{t('Edit plan')}</Button>
              </div>
            ))}
          </div>
        </div>
      )}
    </Page>
  )
}

/* ------------------------------------------------------------ diet plan builder */

const MEAL_TYPES = ['breakfast', 'lunch', 'dinner', 'snack', 'pre_workout', 'post_workout']
const mealLabel = (m) => m.replace('_', ' ').replace(/^./, (c) => c.toUpperCase())
const blankMeal = (type = 'breakfast') => ({ key: Math.random(), meal_type: type, name: '', description: '', calories: '', protein_g: '', carbs_g: '', fats_g: '', scheduled_time: '' })
const blankSupp = () => ({ key: Math.random(), supplement_id: '', dosage: '', frequency: 'daily', timing: '', remind_time: '' })
const num = (v) => (v === '' || v === null || v === undefined ? null : Number(v))

function PlanBuilder({ plan, athleteId, clients, onClose, onSaved }) {
  const { t, number } = usePrefs()
  const { toast } = useNotify()
  const catalog = useApi('/nutritionist/supplements')
  const [form, setForm] = useState(() => ({
    athlete_id: plan?.athlete_id || athleteId || '',
    title: plan?.title || '',
    description: plan?.description || '',
    daily_calories_target: plan?.daily_calories_target || 2200,
    protein_g: plan?.macros_target?.protein_g ?? '',
    carbs_g: plan?.macros_target?.carbs_g ?? '',
    fat_g: plan?.macros_target?.fat_g ?? '',
    price: plan?.price ?? '',
    plan_duration_type: plan?.plan_duration_type || 'weekly',
    start_date: plan?.start_date || todayISO(),
    is_active: plan ? plan.is_active : true,
  }))
  const [meals, setMeals] = useState(() =>
    plan?.meals.length ? plan.meals.map((m) => ({ ...blankMeal(), ...m, key: m.meal_id, description: m.description || '', protein_g: m.protein_g ?? '', carbs_g: m.carbs_g ?? '', fats_g: m.fats_g ?? '', scheduled_time: m.scheduled_time || '' })) : [blankMeal('breakfast'), blankMeal('lunch'), blankMeal('dinner')]
  )
  const [supps, setSupps] = useState(() =>
    plan ? plan.supplements.map((s) => ({ ...blankSupp(), ...s, key: s.supplement_id, timing: s.timing || '' })) : []
  )
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })
  const setMeal = (key, patch) => setMeals(meals.map((m) => (m.key === key ? { ...m, ...patch } : m)))
  const setSupp = (key, patch) => setSupps(supps.map((s) => (s.key === key ? { ...s, ...patch } : s)))
  const total = meals.reduce((sum, m) => sum + (Number(m.calories) || 0), 0)

  const submit = async () => {
    setBusy(true)
    setErrors({})
    const payload = {
      title: form.title,
      description: form.description || null,
      daily_calories_target: Number(form.daily_calories_target),
      macros_target: { protein_g: num(form.protein_g), carbs_g: num(form.carbs_g), fat_g: num(form.fat_g) },
      price: num(form.price),
      meals: meals.map((m) => ({
        meal_type: m.meal_type,
        name: m.name,
        description: m.description || null,
        calories: Number(m.calories || 0),
        protein_g: num(m.protein_g),
        carbs_g: num(m.carbs_g),
        fats_g: num(m.fats_g),
        scheduled_time: m.scheduled_time || null,
      })),
      supplements: supps.filter((s) => s.supplement_id).map((s) => ({
        supplement_id: Number(s.supplement_id),
        dosage: s.dosage,
        frequency: s.frequency,
        timing: s.timing || null,
        remind_time: s.remind_time || null,
      })),
    }
    try {
      if (plan) await api.put(`/nutritionist/plans/${plan.nutrition_plan_id}`, { ...payload, is_active: Boolean(form.is_active) })
      else await api.post('/nutritionist/plans', { ...payload, athlete_id: Number(form.athlete_id), plan_duration_type: form.plan_duration_type, start_date: form.start_date })
      toast(t(plan ? 'Plan updated.' : 'Nutrition plan saved and sent to the athlete.'))
      onSaved()
      onClose()
    } catch (e) {
      setErrors(fieldErrors(e))
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const err = (k) => errors[k]

  return (
    <Modal open wide title={t(plan ? 'Edit diet plan' : 'New diet plan')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t(plan ? 'Save changes' : 'Publish plan')}</Button>}>
      <div className="stack">
        <div className="grid grid-3">
          <Field label={t('Client')} error={err('athlete_id')}>
            <Select value={form.athlete_id} onChange={set('athlete_id')} disabled={Boolean(plan)}>
              <option value="">{t('Choose...')}</option>
              {clients.map((c) => <option key={c.athlete_id} value={c.athlete_id}>{c.name}</option>)}
            </Select>
          </Field>
          <Field label={t('Title')} error={err('title')}>
            <Input value={form.title} onChange={set('title')} placeholder={t('e.g. Lean bulk - week 1')} />
          </Field>
          <Field label={t('Price (optional)')} error={err('price')}>
            <Input type="number" min="0" value={form.price} onChange={set('price')} />
          </Field>
        </div>
        <div className="grid grid-3">
          <Field label={t('Duration')}>
            <Select value={form.plan_duration_type} onChange={set('plan_duration_type')} disabled={Boolean(plan)}>
              <option value="weekly">{t('Weekly')}</option>
              <option value="monthly">{t('Monthly')}</option>
            </Select>
          </Field>
          <Field label={t('Start date')} error={err('start_date')}>
            <Input type="date" value={form.start_date} onChange={set('start_date')} disabled={Boolean(plan)} />
          </Field>
          {plan && (
            <Field label={t('Status')}>
              <Select value={form.is_active ? '1' : '0'} onChange={(e) => setForm({ ...form, is_active: e.target.value === '1' })}>
                <option value="1">{t('Active')}</option>
                <option value="0">{t('Inactive')}</option>
              </Select>
            </Field>
          )}
        </div>
        <div className="grid grid-4">
          <Field label={t('Calories / day')} error={err('daily_calories_target')}>
            <Input type="number" min="500" max="10000" value={form.daily_calories_target} onChange={set('daily_calories_target')} />
          </Field>
          <Field label={t('Protein (g)')}><Input type="number" min="0" value={form.protein_g} onChange={set('protein_g')} /></Field>
          <Field label={t('Carbs (g)')}><Input type="number" min="0" value={form.carbs_g} onChange={set('carbs_g')} /></Field>
          <Field label={t('Fat (g)')}><Input type="number" min="0" value={form.fat_g} onChange={set('fat_g')} /></Field>
        </div>
        <Field label={t('Guidance for the client')}>
          <Textarea value={form.description} onChange={set('description')} />
        </Field>

        <div className="row between">
          <h4 className="m0">{t('Meals')}</h4>
          <span className={`small ${Math.abs(total - form.daily_calories_target) > form.daily_calories_target * 0.1 ? 'tone-yellow' : 'muted'}`}>
            {t('Meals total: {n} kcal', { n: number(total) })}
          </span>
        </div>
        {err('meals') && <Alert tone="error">{t(err('meals'))}</Alert>}
        <div className="builder">
          {meals.map((m, i) => (
            <div key={m.key} className="builder-row">
              <Field label={t('Meal')}>
                <Select value={m.meal_type} onChange={(e) => setMeal(m.key, { meal_type: e.target.value })}>
                  {MEAL_TYPES.map((type) => <option key={type} value={type}>{t(mealLabel(type))}</option>)}
                </Select>
              </Field>
              <Field label={t('Time')}>
                <Input type="time" value={m.scheduled_time} onChange={(e) => setMeal(m.key, { scheduled_time: e.target.value })} />
              </Field>
              <Field label={t('Name')} error={err(`meals.${i}.name`)} className="grow-2">
                <Input value={m.name} onChange={(e) => setMeal(m.key, { name: e.target.value })} placeholder={t('e.g. Oats with banana')} />
              </Field>
              <Field label="kcal" error={err(`meals.${i}.calories`)}>
                <Input type="number" min="0" value={m.calories} onChange={(e) => setMeal(m.key, { calories: e.target.value })} />
              </Field>
              <Field label={t('P (g)')}><Input type="number" min="0" value={m.protein_g} onChange={(e) => setMeal(m.key, { protein_g: e.target.value })} /></Field>
              <Field label={t('C (g)')}><Input type="number" min="0" value={m.carbs_g} onChange={(e) => setMeal(m.key, { carbs_g: e.target.value })} /></Field>
              <Field label={t('F (g)')}><Input type="number" min="0" value={m.fats_g} onChange={(e) => setMeal(m.key, { fats_g: e.target.value })} /></Field>
              <Field label={t('Details')} className="grow-2">
                <Input value={m.description} onChange={(e) => setMeal(m.key, { description: e.target.value })} />
              </Field>
              <button type="button" className="icon-btn builder-remove" onClick={() => setMeals(meals.filter((x) => x.key !== m.key))} disabled={meals.length === 1} aria-label={t('Remove')}>✕</button>
            </div>
          ))}
        </div>
        <div>
          <Button variant="ghost" onClick={() => setMeals([...meals, blankMeal('snack')])}>+ {t('Add meal')}</Button>
        </div>
        <p className="muted small">{t('Meals with a time create daily reminders for the client.')}</p>

        <h4 className="m0">{t('Supplements')}</h4>
        <div className="builder">
          {supps.map((s, i) => (
            <div key={s.key} className="builder-row">
              <Field label={t('Supplement')} error={err(`supplements.${i}.supplement_id`)} className="grow-2">
                <Select value={s.supplement_id} onChange={(e) => setSupp(s.key, { supplement_id: e.target.value })}>
                  <option value="">{t('Choose...')}</option>
                  {(catalog.data?.data || []).map((c) => (
                    <option key={c.supplement_id} value={c.supplement_id}>{c.name}{c.brand ? ` (${c.brand})` : ''}</option>
                  ))}
                </Select>
              </Field>
              <Field label={t('Dosage')} error={err(`supplements.${i}.dosage`)}>
                <Input value={s.dosage} onChange={(e) => setSupp(s.key, { dosage: e.target.value })} placeholder="5 g" />
              </Field>
              <Field label={t('Frequency')} error={err(`supplements.${i}.frequency`)}>
                <Input value={s.frequency} onChange={(e) => setSupp(s.key, { frequency: e.target.value })} />
              </Field>
              <Field label={t('Timing')}>
                <Input value={s.timing} onChange={(e) => setSupp(s.key, { timing: e.target.value })} placeholder={t('after training')} />
              </Field>
              <Field label={t('Reminder')}>
                <Input type="time" value={s.remind_time} onChange={(e) => setSupp(s.key, { remind_time: e.target.value })} />
              </Field>
              <button type="button" className="icon-btn builder-remove" onClick={() => setSupps(supps.filter((x) => x.key !== s.key))} aria-label={t('Remove')}>✕</button>
            </div>
          ))}
        </div>
        <div>
          <Button variant="ghost" onClick={() => setSupps([...supps, blankSupp()])}>+ {t('Add supplement')}</Button>
        </div>
        <p className="muted small">{t('Only verified, in-date supplements can be prescribed.')}</p>
      </div>
    </Modal>
  )
}

export function DietPlans() {
  const { t } = usePrefs()
  const { user } = useAuth()
  const { query } = useLocation()
  const { data, loading, error, reload } = useApi('/nutritionist/plans')
  const clients = useApi('/nutritionist/clients')
  const [editing, setEditing] = useState(() => (query.get('athlete') ? 'new' : null))
  const plans = data?.data || []
  const editId = Number(query.get('edit'))
  const fromQuery = editId ? plans.find((p) => p.nutrition_plan_id === editId) : null
  const active = editing === 'new' ? null : editing || fromQuery
  const approved = user.profile?.certification_status === 'approved'

  const close = () => {
    setEditing(null)
    if (query.get('edit') || query.get('athlete')) navigate('/diet-plans', { replace: true })
  }

  return (
    <Page
      eyebrow={t('PLAN DESIGNER')}
      title={t('Diet plans')}
      subtitle={t('Weekly or monthly plans with calorie and macro targets, meals and supplements.')}
      actions={<Button onClick={() => setEditing('new')} disabled={!approved}>+ {t('New diet plan')}</Button>}
    >
      {!approved && (
        <Alert tone="warning">
          {t('Your certificate must be approved before you can publish plans.')} <Link to="/verification" className="link-btn">{t('Go to verification')}</Link>
        </Alert>
      )}
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : plans.length === 0 ? (
        <Empty icon="◉" title={t('No plans yet')} />
      ) : (
        <div className="stack-lg">
          {plans.map((p) => (
            <div key={p.nutrition_plan_id} className="stack-sm">
              <div className="row between">
                <strong>{p.athlete_name}</strong>
                <Button size="sm" variant="ghost" onClick={() => setEditing(p)} disabled={!approved}>{t('Edit')}</Button>
              </div>
              <PlanView plan={p} />
            </div>
          ))}
        </div>
      )}
      {(editing || fromQuery) && approved && (
        <PlanBuilder
          key={active?.nutrition_plan_id || 'new'}
          plan={active}
          athleteId={query.get('athlete')}
          clients={clients.data?.data || []}
          onClose={close}
          onSaved={reload}
        />
      )}
    </Page>
  )
}
