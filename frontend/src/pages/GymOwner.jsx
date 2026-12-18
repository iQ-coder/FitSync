import { useEffect, useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { todayISO, usePrefs } from '../lib/prefs'
import { Link, navigate } from '../lib/router'
import BarChart from '../components/BarChart'
import QrScanner from '../components/QrScanner'
import { MembershipType, VipBadge } from '../components/Vip'
import {
  Alert, Badge, Button, Card, Empty, ErrorBox, Field, Grid, Input, Loader, Modal, Page, Progress, Select, Stat, StatusBadge, Tabs, Textarea,
} from '../components/ui'

/* --------------------------------------------------------------- gym picker */

function useGyms() {
  const gyms = useApi('/owner/gyms')
  const list = gyms.data?.data || []
  const [selected, setSelected] = useState(() => Number(localStorage.getItem('fitsync-gym')) || null)
  const gym = list.find((g) => g.gym_id === selected) || list[0] || null

  useEffect(() => {
    if (gym) localStorage.setItem('fitsync-gym', String(gym.gym_id))
  }, [gym])

  return { gyms, list, gym, select: setSelected }
}

function GymPicker({ list, gym, select }) {
  const { t } = usePrefs()
  if (list.length < 2) return null
  return (
    <Select value={gym?.gym_id || ''} onChange={(e) => select(Number(e.target.value))} className="input w-auto" aria-label={t('Gym')}>
      {list.map((g) => (
        <option key={g.gym_id} value={g.gym_id}>
          {g.name}
        </option>
      ))}
    </Select>
  )
}

/** Page wrapper that resolves the owner's selected gym first. */
function GymPage({ eyebrow, title, subtitle, actions, children }) {
  const { t } = usePrefs()
  const ctx = useGyms()

  return (
    <Page
      eyebrow={eyebrow}
      title={title}
      subtitle={ctx.gym ? `${ctx.gym.name}${subtitle ? ` · ${subtitle}` : ''}` : subtitle}
      actions={
        <>
          <GymPicker {...ctx} />
          {ctx.gym && actions?.(ctx.gym)}
        </>
      }
    >
      <ErrorBox message={ctx.gyms.error} onRetry={ctx.gyms.reload} />
      {ctx.gyms.loading && !ctx.gyms.data && <Loader />}
      {ctx.gyms.data && !ctx.gym && (
        <Empty icon="⌂" title={t('No gym yet')} action={<Link to="/gyms"><Button>{t('Add your gym')}</Button></Link>} />
      )}
      {ctx.gym && children(ctx.gym, ctx.gyms.reload)}
    </Page>
  )
}

/* --------------------------------------------------------------- gyms */

function GymForm({ gym, onClose, onSaved }) {
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [form, setForm] = useState({
    name: gym?.name || '',
    description: gym?.description || '',
    location: gym?.location || '',
    capacity: gym?.capacity || 50,
    session_price: gym?.session_price ?? 10000,
    monthly_price: gym?.monthly_price ?? 150000,
    vip_monthly_price: gym?.vip_monthly_price ?? '',
    opening_hours: gym?.opening_hours || '06:00 - 23:00',
    latitude: gym?.latitude ?? '',
    longitude: gym?.longitude ?? '',
    is_active: gym ? gym.is_active : true,
  })
  const [locating, setLocating] = useState(false)

  // The owner stands in the gym and shares the phone's position.
  const useCurrentLocation = () => {
    if (!navigator.geolocation || !window.isSecureContext) {
      toast(t('This browser cannot share your location here. Choose your city instead.'), 'error')
      return
    }
    setLocating(true)
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setLocating(false)
        setForm((f) => ({ ...f, latitude: pos.coords.latitude.toFixed(6), longitude: pos.coords.longitude.toFixed(6) }))
        toast(t('Location saved.'))
      },
      (err) => {
        setLocating(false)
        toast(t(err.code === 1 ? 'Location permission was denied. Choose your city instead.' : 'Could not get your location. Choose your city instead.'), 'error')
      },
      { enableHighAccuracy: true, timeout: 20000 },
    )
  }

  // Accept "33.5030, 36.2486" pasted from Google Maps into either box.
  const setCoordinate = (k) => (e) => {
    const pair = e.target.value.match(/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/)
    if (pair) setForm({ ...form, latitude: pair[1], longitude: pair[2] })
    else setForm({ ...form, [k]: e.target.value })
  }
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const submit = async () => {
    setBusy(true)
    setErrors({})
    const payload = { ...form, capacity: Number(form.capacity), session_price: Number(form.session_price), monthly_price: Number(form.monthly_price),
      vip_monthly_price: form.vip_monthly_price === '' ? null : Number(form.vip_monthly_price),
      latitude: form.latitude === '' ? null : Number(form.latitude),
      longitude: form.longitude === '' ? null : Number(form.longitude) }
    try {
      if (gym) await api.put(`/owner/gyms/${gym.gym_id}`, payload)
      else await api.post('/owner/gyms', payload)
      toast(t(gym ? 'Gym updated.' : 'Gym created.'))
      onSaved()
      onClose()
    } catch (e) {
      setErrors(fieldErrors(e))
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open title={t(gym ? 'Edit gym' : 'Add gym')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t('Save')}</Button>}>
      <div className="stack">
        <div className="grid grid-2">
          <Field label={t('Name')} error={errors.name}><Input value={form.name} onChange={set('name')} /></Field>
          <Field label={t('Location')} error={errors.location}><Input value={form.location} onChange={set('location')} /></Field>
        </div>
        <div className="grid grid-3">
          <Field label={t('Capacity')} error={errors.capacity}><Input type="number" min="1" value={form.capacity} onChange={set('capacity')} /></Field>
          <Field label={t('Monthly price')} error={errors.monthly_price}><Input type="number" min="0" value={form.monthly_price} onChange={set('monthly_price')} /></Field>
          <Field label={t('Single visit price')} error={errors.session_price}><Input type="number" min="0" value={form.session_price} onChange={set('session_price')} /></Field>
        </div>
        <Field label={`★ ${t('VIP monthly price')}`} hint={t('Empty = no VIP. VIP members take all classes of this gym for free and are first on waiting lists.')} error={errors.vip_monthly_price}>
          <Input type="number" min="0" value={form.vip_monthly_price} onChange={set('vip_monthly_price')} />
        </Field>
        <Field label={t('Opening hours')}><Input value={form.opening_hours} onChange={set('opening_hours')} /></Field>
        <div className="stack-sm">
          <span className="field-label">{t('Map position')}</span>
          <div className="nearby-controls">
            <Field label={t('Latitude')} error={errors.latitude}><Input inputMode="decimal" dir="ltr" value={form.latitude} onChange={setCoordinate('latitude')} placeholder="33.5030" /></Field>
            <Field label={t('Longitude')} error={errors.longitude}><Input inputMode="decimal" dir="ltr" value={form.longitude} onChange={setCoordinate('longitude')} placeholder="36.2486" /></Field>
            <Button variant="ghost" onClick={useCurrentLocation} busy={locating}>📍 {t('Use my current location')}</Button>
            {(form.latitude !== '' || form.longitude !== '') && (
              <Button variant="ghost" onClick={() => setForm({ ...form, latitude: '', longitude: '' })}>{t('Clear')}</Button>
            )}
          </div>
          <span className="field-hint">{t('Press the button while you are at the gym, or paste the numbers from Google Maps (right-click the gym on the map). Without a position the gym does not appear in "Gyms near me".')}</span>
        </div>
        <Field label={t('Description')}><Textarea value={form.description} onChange={set('description')} /></Field>
        {gym && (
          <label className="row gap-sm">
            <input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />
            {t('Listed and accepting members')}
          </label>
        )}
      </div>
    </Modal>
  )
}

export function Gyms() {
  const { t, money } = usePrefs()
  const { data, loading, error, reload } = useApi('/owner/gyms')
  const [editing, setEditing] = useState(null)
  const list = data?.data || []

  return (
    <Page eyebrow={t('GYM MANAGEMENT')} title={t('My Gyms')} actions={<Button onClick={() => setEditing('new')}>+ {t('Add gym')}</Button>}>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : list.length === 0 ? (
        <Empty icon="⌂" title={t('No gym yet')} text={t('Add your gym to sell memberships and manage check-ins.')} />
      ) : (
        <div className="grid grid-2">
          {list.map((g) => (
            <Card key={g.gym_id}>
              <div className="row between">
                <h3 className="m0">{g.name}</h3>
                {g.is_active ? <Badge tone="green">{t('Listed')}</Badge> : <Badge>{t('Hidden')}</Badge>}
              </div>
              <p className="muted small">📍 {g.location} · 🕒 {g.opening_hours || '—'}</p>
              <Grid cols={3}>
                <Stat label={t('Members')} value={g.active_members_count} />
                <Stat label={t('Trainers')} value={g.trainers_count} />
                <Stat label={t('Equipment')} value={g.equipment_count} />
              </Grid>
              <p className="small">
                {t('Monthly')}: <strong>{money(g.monthly_price)}</strong> · {g.vip_monthly_price !== null && <>VIP: <strong>{money(g.vip_monthly_price)}</strong> · </>}{t('Single visit')}: <strong>{money(g.session_price)}</strong> · {t('Capacity')}: {g.capacity}
              </p>
              <div className="row gap-sm">
                <Button size="sm" variant="ghost" onClick={() => setEditing(g)}>{t('Edit')}</Button>
                <Link to={`/gyms/${g.gym_id}`} className="btn btn-subtle btn-sm">{t('Public page')}</Link>
              </div>
            </Card>
          ))}
        </div>
      )}
      {editing && <GymForm gym={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </Page>
  )
}

/* --------------------------------------------------------------- members */

function MembersContent({ gym }) {
  const { t, date, money } = usePrefs()
  const { toast } = useNotify()
  const [status, setStatus] = useState('all')
  const { data, loading, error, reload } = useApi(`/owner/gyms/${gym.gym_id}/memberships`, { status })
  const [adding, setAdding] = useState(false)
  const [form, setForm] = useState({ email: '', membership_type: 'monthly', tier: 'standard', start_date: todayISO() })
  const [busy, setBusy] = useState(null)
  const list = data?.data || []

  const act = async (key, fn, msg) => {
    setBusy(key)
    try {
      await fn()
      toast(t(msg))
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
    }
  }

  const base = `/owner/gyms/${gym.gym_id}/memberships`

  return (
    <>
      <div className="row between wrap gap">
        <Tabs
          tabs={['all', 'active', 'pending', 'expired', 'cancelled'].map((s) => ({ key: s, label: t(s.charAt(0).toUpperCase() + s.slice(1)) }))}
          value={status}
          onChange={setStatus}
        />
        <Button onClick={() => setAdding(true)}>+ {t('Register member')}</Button>
      </div>
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="♙" title={t('No memberships')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Member')}</th>
                  <th>{t('Type')}</th>
                  <th>{t('Valid')}</th>
                  <th>{t('Price')}</th>
                  <th>{t('Status')}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((m) => (
                  <tr key={m.membership_id}>
                    <td>
                      <strong>{m.athlete_name}</strong>
                      <div className="muted small">{m.athlete_email}</div>
                    </td>
                    <td><MembershipType membership={m} /></td>
                    <td className="small">{date(m.start_date)} → {date(m.end_date)}</td>
                    <td>{money(m.price)}</td>
                    <td><StatusBadge status={m.status} /></td>
                    <td className="end nowrap">
                      {m.status === 'pending' && (
                        <Button size="sm" busy={busy === `pay${m.membership_id}`} onClick={() => act(`pay${m.membership_id}`, () => api.post(`${base}/${m.membership_id}/confirm-payment`), 'Payment confirmed. Membership is active.')}>
                          {t('Confirm payment')}
                        </Button>
                      )}
                      {m.upgrade_price !== null && (
                        <Button
                          size="sm"
                          variant="ghost"
                          busy={busy === `vip${m.membership_id}`}
                          onClick={() => window.confirm(t('Make {name} a VIP member? Take {amount} in cash for the days that are left.', { name: m.athlete_name, amount: money(m.upgrade_price) })) && act(`vip${m.membership_id}`, () => api.post(`${base}/${m.membership_id}/upgrade`, { expected_price: m.upgrade_price }), 'Upgraded to VIP.')}
                        >
                          ★ {t('Make VIP')}
                        </Button>
                      )}
                      {['active', 'expired'].includes(m.status) && (
                        <Button size="sm" variant="ghost" busy={busy === `renew${m.membership_id}`} onClick={() => act(`renew${m.membership_id}`, () => api.post(`${base}/${m.membership_id}/renew`), 'Membership renewed.')}>
                          {t('Renew')}
                        </Button>
                      )}
                      {m.status === 'active' && (
                        <Button
                          size="sm"
                          variant="subtle"
                          onClick={() => window.confirm(t('Cancel this membership?')) && act(`cancel${m.membership_id}`, () => api.post(`${base}/${m.membership_id}/cancel`), 'Membership cancelled.')}
                        >
                          {t('Cancel')}
                        </Button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      <Modal
        open={adding}
        title={t('Register member')}
        onClose={() => setAdding(false)}
        footer={
          <Button
            busy={busy === 'add'}
            onClick={async () => {
              setBusy('add')
              try {
                await api.post(base, form)
                toast(t('Membership registered.'))
                setAdding(false)
                setForm({ ...form, email: '' })
                reload()
              } catch (e) {
                toast(t(errorMessage(e)), 'error')
              } finally {
                setBusy(null)
              }
            }}
          >
            {t('Register (paid at desk)')}
          </Button>
        }
      >
        <div className="stack">
          <Field label={t("Athlete's email")} hint={t('The athlete must already have a FitSync account.')}>
            <Input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          </Field>
          <div className="grid grid-2">
            <Field label={t('Type')}>
              <Select value={form.membership_type} onChange={(e) => setForm({ ...form, membership_type: e.target.value })}>
                <option value="monthly">{t('Monthly')}</option>
                <option value="quarterly">{t('Quarterly')}</option>
                <option value="yearly">{t('Yearly')}</option>
              </Select>
            </Field>
            {gym.vip_monthly_price !== null && (
              <Field label={t('Level')}>
                <Select value={form.tier} onChange={(e) => setForm({ ...form, tier: e.target.value })}>
                  <option value="standard">{t('Standard')}</option>
                  <option value="vip">★ VIP</option>
                </Select>
              </Field>
            )}
            <Field label={t('Start date')}>
              <Input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} />
            </Field>
          </div>
        </div>
      </Modal>
    </>
  )
}

export function Members() {
  const { t } = usePrefs()
  return (
    <GymPage eyebrow={t('GYM MANAGEMENT')} title={t('Members')} subtitle={t('memberships and renewals')}>
      {(gym) => <MembersContent key={gym.gym_id} gym={gym} />}
    </GymPage>
  )
}

/* --------------------------------------------------------------- trainers */

function TrainersContent({ gym }) {
  const { t, date } = usePrefs()
  const { toast } = useNotify()
  const base = `/owner/gyms/${gym.gym_id}/trainers`
  const { data, loading, error, reload } = useApi(base)
  const [form, setForm] = useState({ email: '', employment_type: 'full_time', hire_date: todayISO() })
  const [busy, setBusy] = useState(false)
  const list = data?.data || []

  const add = async (e) => {
    e.preventDefault()
    setBusy(true)
    try {
      await api.post(base, form)
      toast(t('Trainer linked to the gym.'))
      setForm({ ...form, email: '' })
      reload()
    } catch (err) {
      toast(t(errorMessage(err)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const update = async (tr, patch) => {
    try {
      await api.put(`${base}/${tr.id}`, patch)
      reload()
    } catch (err) {
      toast(t(errorMessage(err)), 'error')
    }
  }

  const remove = async (tr) => {
    if (!window.confirm(t('Remove {name} from this gym?', { name: tr.name }))) return
    try {
      await api.delete(`${base}/${tr.id}`)
      reload()
    } catch (err) {
      toast(t(errorMessage(err)), 'error')
    }
  }

  return (
    <div className="stack-lg">
      <Card title={t('Add a trainer')}>
        <form className="filters" onSubmit={add}>
          <Field label={t("Trainer's email")}>
            <Input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />
          </Field>
          <Field label={t('Employment')}>
            <Select value={form.employment_type} onChange={(e) => setForm({ ...form, employment_type: e.target.value })}>
              <option value="full_time">{t('Full time')}</option>
              <option value="part_time">{t('Part time')}</option>
              <option value="freelance">{t('Freelance')}</option>
            </Select>
          </Field>
          <Field label={t('Hire date')}>
            <Input type="date" value={form.hire_date} onChange={(e) => setForm({ ...form, hire_date: e.target.value })} />
          </Field>
          <Button type="submit" busy={busy}>{t('Add')}</Button>
        </form>
      </Card>
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="🏋" title={t('No trainers yet')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Trainer')}</th>
                  <th>{t('Verification')}</th>
                  <th>{t('Employment')}</th>
                  <th>{t('Since')}</th>
                  <th>{t('Status')}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((tr) => (
                  <tr key={tr.id}>
                    <td>
                      <strong>{tr.name}</strong>
                      <div className="muted small">{tr.email} · {tr.specialty || '—'}</div>
                    </td>
                    <td><StatusBadge status={tr.certification_status} /></td>
                    <td>
                      <Select value={tr.employment_type} onChange={(e) => update(tr, { employment_type: e.target.value })} className="input input-sm">
                        <option value="full_time">{t('Full time')}</option>
                        <option value="part_time">{t('Part time')}</option>
                        <option value="freelance">{t('Freelance')}</option>
                      </Select>
                    </td>
                    <td className="small">{date(tr.hire_date)}</td>
                    <td>
                      <button type="button" className="link-btn" onClick={() => update(tr, { status: tr.status === 'active' ? 'inactive' : 'active' })}>
                        <StatusBadge status={tr.status} />
                      </button>
                    </td>
                    <td className="end">
                      <Button size="sm" variant="subtle" onClick={() => remove(tr)}>✕</Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </div>
  )
}

export function GymTrainers() {
  const { t } = usePrefs()
  return (
    <GymPage eyebrow={t('GYM MANAGEMENT')} title={t('Trainers')}>
      {(gym) => <TrainersContent key={gym.gym_id} gym={gym} />}
    </GymPage>
  )
}

/* --------------------------------------------------------------- equipment */

function EquipmentContent({ gym }) {
  const { t, date } = usePrefs()
  const { toast } = useNotify()
  const base = `/owner/gyms/${gym.gym_id}`
  const { data, loading, error, reload } = useApi(`${base}/equipment`)
  const [form, setForm] = useState({ name: '', type: '' })
  const [plan, setPlan] = useState(null)
  const [busy, setBusy] = useState(false)
  const list = data?.data || []

  const run = async (fn, msg) => {
    try {
      await fn()
      if (msg) toast(t(msg))
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  return (
    <div className="stack-lg">
      <Card title={t('Add equipment')}>
        <form
          className="filters"
          onSubmit={async (e) => {
            e.preventDefault()
            setBusy(true)
            await run(() => api.post(`${base}/equipment`, { name: form.name, type: form.type || null }), 'Equipment added.')
            setForm({ name: '', type: '' })
            setBusy(false)
          }}
        >
          <Field label={t('Name')}><Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required /></Field>
          <Field label={t('Type')}><Input value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })} placeholder={t('e.g. cardio')} /></Field>
          <Button type="submit" busy={busy}>{t('Add')}</Button>
        </form>
      </Card>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : list.length === 0 ? (
        <Empty icon="⚙" title={t('No equipment yet')} />
      ) : (
        <div className="grid grid-2">
          {list.map((eq) => {
            const upcoming = eq.maintenance.filter((m) => m.status === 'scheduled')
            return (
              <Card key={eq.equipment_id}>
                <div className="row between">
                  <div>
                    <strong>{eq.name}</strong> {eq.type && <span className="muted small">· {eq.type}</span>}
                  </div>
                  <Select value={eq.status} onChange={(e) => run(() => api.put(`${base}/equipment/${eq.equipment_id}`, { status: e.target.value }))} className="input input-sm w-auto">
                    <option value="operational">{t('Operational')}</option>
                    <option value="maintenance">{t('Maintenance')}</option>
                    <option value="out_of_order">{t('Out of order')}</option>
                  </Select>
                </div>
                <div className="list">
                  {upcoming.length === 0 && <p className="muted small m0">{t('No maintenance scheduled.')}</p>}
                  {upcoming.slice(0, 4).map((m) => (
                    <div key={m.maintenance_id} className="row between">
                      <span className="small">
                        🔧 {date(m.scheduled_date)} {m.notes && <span className="muted">· {m.notes}</span>}
                        {m.scheduled_date < todayISO() && <Badge tone="red">{t('Overdue')}</Badge>}
                      </span>
                      <span className="row gap-sm">
                        <button type="button" className="link-btn small" onClick={() => run(() => api.put(`${base}/maintenance/${m.maintenance_id}`, { status: 'done' }), 'Marked as done.')}>
                          {t('Done')}
                        </button>
                        <button type="button" className="link-btn small" onClick={() => run(() => api.put(`${base}/maintenance/${m.maintenance_id}`, { status: 'cancelled' }))}>
                          ✕
                        </button>
                      </span>
                    </div>
                  ))}
                </div>
                <div className="row gap-sm">
                  <Button size="sm" variant="ghost" onClick={() => setPlan({ equipment: eq, scheduled_date: todayISO(), notes: '', repeat_every_days: '', occurrences: 1 })}>
                    + {t('Schedule maintenance')}
                  </Button>
                  <Button size="sm" variant="subtle" onClick={() => window.confirm(t('Delete this equipment?')) && run(() => api.delete(`${base}/equipment/${eq.equipment_id}`))}>
                    {t('Delete')}
                  </Button>
                </div>
              </Card>
            )
          })}
        </div>
      )}
      {plan && (
        <Modal
          open
          title={t('Schedule maintenance: {name}', { name: plan.equipment.name })}
          onClose={() => setPlan(null)}
          footer={
            <Button
              onClick={async () => {
                const payload = { scheduled_date: plan.scheduled_date, notes: plan.notes || null }
                if (plan.repeat_every_days) Object.assign(payload, { repeat_every_days: Number(plan.repeat_every_days), occurrences: Number(plan.occurrences) })
                await run(() => api.post(`${base}/equipment/${plan.equipment.equipment_id}/maintenance`, payload), 'Maintenance scheduled.')
                setPlan(null)
              }}
            >
              {t('Save')}
            </Button>
          }
        >
          <div className="stack">
            <Field label={t('Date')}><Input type="date" value={plan.scheduled_date} onChange={(e) => setPlan({ ...plan, scheduled_date: e.target.value })} /></Field>
            <div className="grid grid-2">
              <Field label={t('Repeat every (days)')} hint={t('Leave empty for a single visit.')}>
                <Input type="number" min="1" max="365" value={plan.repeat_every_days} onChange={(e) => setPlan({ ...plan, repeat_every_days: e.target.value })} />
              </Field>
              <Field label={t('Number of visits')}>
                <Input type="number" min="1" max="24" value={plan.occurrences} onChange={(e) => setPlan({ ...plan, occurrences: e.target.value })} disabled={!plan.repeat_every_days} />
              </Field>
            </div>
            <Field label={t('Notes')}><Textarea value={plan.notes} onChange={(e) => setPlan({ ...plan, notes: e.target.value })} /></Field>
          </div>
        </Modal>
      )}
    </div>
  )
}

export function Equipment() {
  const { t } = usePrefs()
  return (
    <GymPage eyebrow={t('GYM MANAGEMENT')} title={t('Equipment')} subtitle={t('status and maintenance schedule')}>
      {(gym) => <EquipmentContent key={gym.gym_id} gym={gym} />}
    </GymPage>
  )
}

/* --------------------------------------------------------------- check-in */

function CheckInContent({ gym }) {
  const { t, time } = usePrefs()
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)
  const attendance = useApi(`/owner/gyms/${gym.gym_id}/attendance`)

  const check = async (code) => {
    setBusy(true)
    try {
      const res = await api.post(`/owner/gyms/${gym.gym_id}/check-in`, { code })
      setResult(res.data)
      attendance.reload()
    } catch (e) {
      setResult(e.response?.data?.access ? e.response.data : { access: 'denied', message: errorMessage(e) })
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="grid grid-2">
      <Card title={t('Scan member QR')}>
        <QrScanner onScan={check} busy={busy} continuous />
      </Card>
      <div className="stack-lg">
        <Card title={t('Result')}>
          {!result ? (
            <Empty icon="⌗" title={t('Waiting for a scan')} />
          ) : (
            <div className={`gate gate-${result.access}`}>
              <div className="gate-icon">{result.access === 'granted' ? '✓' : '✕'}</div>
              <h2>{t(result.access === 'granted' ? 'Access granted' : 'Access denied')}</h2>
              {result.member && <strong>{result.member} {result.tier === 'vip' && <VipBadge />}</strong>}
              <p>{t(result.message)}</p>
              {result.membership_end_date && <p className="small">{t('Membership valid until {d}', { d: result.membership_end_date })}</p>}
            </div>
          )}
        </Card>
        <Card title={t("Today's check-ins")} subtitle={t('{n} visits', { n: attendance.data?.data?.length || 0 })}>
          {(attendance.data?.data || []).length === 0 ? (
            <p className="muted">{t('No visits yet today.')}</p>
          ) : (
            <div className="list">
              {attendance.data.data.map((a) => (
                <div key={a.attendance_id} className="row between">
                  <span>{a.member}</span>
                  <span className="muted small">
                    {time(a.check_in_time)} · {t(a.via === 'membership' ? 'Membership' : 'Booking')}
                  </span>
                </div>
              ))}
            </div>
          )}
        </Card>
      </div>
    </div>
  )
}

export function CheckIn() {
  const { t } = usePrefs()
  return (
    <GymPage eyebrow={t('ENTRANCE')} title={t('Check-in Scanner')} subtitle={t('scan the member QR code')}>
      {(gym) => <CheckInContent key={gym.gym_id} gym={gym} />}
    </GymPage>
  )
}

/* --------------------------------------------------------------- reports */

// Syrian week: Saturday first. ISO weekdays, 1 = Monday.
const WEEK_ORDER = [6, 7, 1, 2, 3, 4, 5]

function ReportContent({ gym }) {
  const { t, lang, money, number, date, weekday } = usePrefs()
  const [month, setMonth] = useState(todayISO().slice(0, 7))
  const { data, loading, error, reload } = useApi(`/owner/gyms/${gym.gym_id}/report`, { month })
  const r = data
  const locale = lang === 'ar' ? 'ar-SY' : 'en-GB'
  const isThisMonth = month === todayISO().slice(0, 7)

  const monthName = (ym, style = 'short') =>
    new Intl.DateTimeFormat(locale, { month: style, year: style === 'long' ? 'numeric' : undefined, timeZone: 'UTC' }).format(new Date(`${ym}-15T12:00:00Z`))
  // 1 Jan 2024 was a Monday, so day n of that week is ISO weekday n.
  const dayIso = (w) => `2024-01-0${w}`
  const shortDay = (w) => new Intl.DateTimeFormat(locale, { weekday: 'short', timeZone: 'UTC' }).format(new Date(`${dayIso(w)}T12:00:00Z`))
  const hourLabel = (h) => `${String(h).padStart(2, '0')}:00`

  let hours = []
  if (r) {
    const used = r.visits_by_hour.map((v, h) => (v ? h : null)).filter((h) => h !== null)
    const from = used.length ? Math.min(...used) : 6
    const to = used.length ? Math.max(...used) : 22
    for (let h = from; h <= to; h++) hours.push(h)
  }
  const busiestHour = r && r.attendance_total ? r.visits_by_hour.indexOf(Math.max(...r.visits_by_hour)) : null
  const busiestDay = r && r.attendance_total ? r.visits_by_weekday.indexOf(Math.max(...r.visits_by_weekday)) + 1 : null
  const classes = r?.classes
  const ren = r?.renewals

  return (
    <div className="stack-lg">
      <div className="row gap-sm">
        <Field label={t('Month')}>
          <Input type="month" value={month} max={todayISO().slice(0, 7)} onChange={(e) => e.target.value && setMonth(e.target.value)} />
        </Field>
        <Button variant="ghost" onClick={() => window.print()}>🖨 {t('Print')}</Button>
      </div>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !r && <Loader />}
      {r && (
        <div className="stack-lg print-area">
          {isThisMonth && <p className="muted small m0">{t('This month is not over yet, so the numbers are so far.')}</p>}
          <Grid cols={4}>
            <Stat
              label={t('Visits')}
              value={number(r.attendance_total)}
              hint={`${t('{n} unique members', { n: r.unique_members })} · ${t('{month}: {n}', { month: monthName(r.previous.month), n: number(r.previous.attendance_total) })}`}
            />
            <Stat
              label={t('Revenue')}
              value={money(r.revenue_total)}
              hint={t('{month}: {n}', { month: monthName(r.previous.month), n: money(r.previous.revenue_total) })}
            />
            <Stat label={t('Active members')} value={r.active_members} hint={`${t('{n} new this month', { n: r.new_memberships })}${r.vip_members ? ` · VIP: ${r.vip_members}` : ''}`} />
            <Stat
              label={t('Renewed')}
              value={ren.renewal_percent === null ? '—' : `${ren.renewal_percent}%`}
              hint={ren.ended ? t('{renewed} of {ended} memberships that ended', { renewed: ren.renewed, ended: ren.ended }) : t('No memberships ended this month.')}
            />
          </Grid>

          <Card title={t('Money, last 6 months')} subtitle={`${t('Memberships')}: ${money(r.revenue_memberships)} · ${t('Classes and sessions')}: ${money(r.revenue_sessions)}`}>
            <BarChart
              data={r.revenue_trend.map((m) => ({
                label: monthName(m.month),
                value: m.total,
                tooltip: `${monthName(m.month, 'long')} · ${t('Memberships')}: ${money(m.memberships)} · ${t('Classes and sessions')}: ${money(m.sessions)}`,
              }))}
              format={money}
              everyNthLabel={lang === 'ar' ? 2 : 1}
              ariaLabel={t('Money, last 6 months')}
            />
          </Card>

          <Grid cols={2}>
            <Card title={t('Busiest hours')} subtitle={busiestHour !== null ? t('Most visits between {from} and {to}.', { from: hourLabel(busiestHour), to: hourLabel(busiestHour + 1) }) : null}>
              {r.attendance_total ? (
                <BarChart
                  data={hours.map((h) => ({ label: hourLabel(h), value: r.visits_by_hour[h], tooltip: `${hourLabel(h)}–${hourLabel(h + 1)}` }))}
                  format={(v) => t('{n} visits', { n: v })}
                  everyNthLabel={3}
                  ariaLabel={t('Busiest hours')}
                />
              ) : (
                <p className="muted small m0">{t('No visits this month.')}</p>
              )}
            </Card>
            <Card title={t('Busiest days')} subtitle={busiestDay ? t('Busiest day: {day}.', { day: weekday(dayIso(busiestDay)) }) : null}>
              {r.attendance_total ? (
                <BarChart
                  data={WEEK_ORDER.map((w) => ({ label: shortDay(w), value: r.visits_by_weekday[w - 1], tooltip: weekday(dayIso(w)) }))}
                  format={(v) => t('{n} visits', { n: v })}
                  everyNthLabel={1}
                  ariaLabel={t('Busiest days')}
                />
              ) : (
                <p className="muted small m0">{t('No visits this month.')}</p>
              )}
            </Card>
          </Grid>

          <Card title={t('Daily visits')}>
            <BarChart
              data={r.attendance_daily.map((d) => ({ label: number(Number(d.date.slice(8))), value: d.count, tooltip: date(d.date) }))}
              format={(v) => t('{n} visits', { n: v })}
              everyNthLabel={5}
              ariaLabel={t('Daily visits')}
            />
          </Card>

          <Card
            title={t('Classes')}
            subtitle={
              classes.held
                ? `${t('{n} classes held', { n: classes.held })} · ${t('{n}% of places booked', { n: classes.fill_percent })}${classes.show_percent !== null ? ` · ${t('{n}% of booked members came', { n: classes.show_percent })}` : ''}`
                : null
            }
          >
            {classes.held === 0 ? (
              <p className="muted small m0">{t('No classes took place this month.')}</p>
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead>
                    <tr>
                      <th>{t('Class')}</th>
                      <th>{t('Held')}</th>
                      <th>{t('Places booked')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {classes.by_class.map((c) => (
                      <tr key={c.title}>
                        <td>
                          <strong>{c.title}</strong>
                        </td>
                        <td>{c.sessions}</td>
                        <td className="report-fill">
                          <span className="small">
                            {c.booked}/{c.seats} · {c.fill_percent}%
                            {c.full_sessions > 0 && <span className="muted"> · {t('full {n}×', { n: c.full_sessions })}</span>}
                          </span>
                          <Progress value={c.fill_percent} />
                          {c.show_percent !== null && <span className="muted small">{t('{n}% came', { n: c.show_percent })}</span>}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>

          <Grid cols={2}>
            <Card title={t('Did not renew')} subtitle={t('Their membership ended this month and they have not come back yet.')}>
              <MemberList
                members={ren.not_renewed}
                when={(m) => t('Ended {date}', { date: date(m.end_date) })}
                empty={ren.ended ? t('Everyone whose membership ended this month renewed.') : t('No memberships ended this month.')}
              />
            </Card>
            {isThisMonth && (
              <Card title={t('Ending in the next 14 days')} subtitle={t('Not renewed yet. A short message now often keeps a member.')}>
                <MemberList members={r.ending_soon} when={(m) => t('Ends {date}', { date: date(m.end_date) })} empty={t('No memberships end in the next 14 days.')} />
              </Card>
            )}
          </Grid>

          {r.equipment_in_maintenance > 0 && (
            <Alert tone="warning">
              {t('{n} machines need attention.', { n: r.equipment_in_maintenance })} {t('{n} upcoming maintenance visits', { n: r.upcoming_maintenance })}.{' '}
              <Link to="/gym/equipment" className="link-btn">{t('Equipment')}</Link>
            </Alert>
          )}
        </div>
      )}
    </div>
  )
}

function MemberList({ members, when, empty }) {
  const { t } = usePrefs()
  if (!members.length) return <p className="muted small m0">{empty}</p>
  return (
    <div className="list">
      {members.map((m) => (
        <div key={m.membership_id} className="row between gap-sm">
          <span className="stack-xs">
            <strong>{m.name}</strong>
            <span className="muted small row gap-sm wrap">
              <MembershipType membership={m} /> · {when(m)}
            </span>
          </span>
          {m.user_id && (
            <Button size="sm" variant="subtle" className="no-print" onClick={() => navigate(`/messages?user=${m.user_id}`)}>
              {t('Message')}
            </Button>
          )}
        </div>
      ))}
    </div>
  )
}

export function Reports() {
  const { t } = usePrefs()
  return (
    <GymPage eyebrow={t('ANALYTICS')} title={t('Reports')} subtitle={t('attendance and revenue')}>
      {(gym) => <ReportContent key={gym.gym_id} gym={gym} />}
    </GymPage>
  )
}
