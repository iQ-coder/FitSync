import { useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { TIMEZONE, dayKey, shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { Alert, Badge, Button, Card, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select, StatusBadge, Tabs } from '../components/ui'

/** "2026-12-20" + "18:30" in Damascus time -> ISO string with the right offset. */
function toIso(date, time) {
  const guess = new Date(`${date}T${time}:00Z`)
  const parts = new Intl.DateTimeFormat('en-US', { timeZone: TIMEZONE, timeZoneName: 'longOffset' }).formatToParts(guess)
  const offset = (parts.find((p) => p.type === 'timeZoneName')?.value || 'GMT+03:00').replace('GMT', '') || '+00:00'
  return `${date}T${time}:00${offset}`
}

function localParts(iso) {
  const date = dayKey(iso)
  const time = new Intl.DateTimeFormat('en-GB', { timeZone: TIMEZONE, hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date(iso))
  return { date, time }
}

function SlotForm({ slot, gyms, onClose, onSaved }) {
  const { user } = useAuth()
  const { t } = usePrefs()
  const { toast } = useNotify()
  const isOwner = user.role === 'gym_owner'
  const start = slot ? localParts(slot.start_time) : { date: shiftISO(todayISO(), 1), time: '10:00' }
  const end = slot ? localParts(slot.end_time) : { time: '11:00' }
  const [form, setForm] = useState({
    date: start.date,
    start: start.time,
    end: end.time,
    session_mode: slot?.session_mode || 'in_person',
    capacity: slot?.capacity || (isOwner ? 10 : 1),
    price: slot ? slot.price : '',
    repeat_weeks: 0,
    gym_id: slot?.gym_id || gyms?.[0]?.gym_id || '',
  })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const submit = async () => {
    setBusy(true)
    setErrors({})
    const payload = {
      start_time: toIso(form.date, form.start),
      end_time: toIso(form.date, form.end),
      session_mode: isOwner ? 'in_person' : form.session_mode,
      capacity: Number(form.capacity),
      price: form.price === '' ? null : Number(form.price),
    }
    try {
      if (slot) {
        await api.put(`/slots/${slot.slot_id}`, payload)
        toast(t('Slot updated. Booked athletes were notified.'))
      } else {
        const res = await api.post('/slots', { ...payload, repeat_weeks: Number(form.repeat_weeks), ...(isOwner ? { gym_id: Number(form.gym_id) } : {}) })
        toast(t(res.data.message))
      }
      onSaved()
      onClose()
    } catch (e) {
      setErrors(fieldErrors(e))
      if (!e.response?.data?.errors) toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open title={t(slot ? 'Edit slot' : 'New availability')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t('Save')}</Button>}>
      <div className="stack">
        {isOwner && !slot && (
          <Field label={t('Gym')} error={errors.gym_id}>
            <Select value={form.gym_id} onChange={set('gym_id')}>
              {gyms.map((g) => (
                <option key={g.gym_id} value={g.gym_id}>
                  {g.name}
                </option>
              ))}
            </Select>
          </Field>
        )}
        <div className="grid grid-3">
          <Field label={t('Date')} error={errors.start_time}>
            <Input type="date" min={todayISO()} value={form.date} onChange={set('date')} />
          </Field>
          <Field label={t('From')}>
            <Input type="time" value={form.start} onChange={set('start')} />
          </Field>
          <Field label={t('To')} error={errors.end_time}>
            <Input type="time" value={form.end} onChange={set('end')} />
          </Field>
        </div>
        <div className="grid grid-3">
          {!isOwner && (
            <Field label={t('Mode')} error={errors.session_mode}>
              <Select value={form.session_mode} onChange={set('session_mode')}>
                <option value="in_person">{t('In person')}</option>
                <option value="online">{t('Online (video)')}</option>
              </Select>
            </Field>
          )}
          <Field label={t('Capacity')} error={errors.capacity}>
            <Input type="number" min={slot?.booked_count || 1} max="500" value={form.capacity} onChange={set('capacity')} />
          </Field>
          <Field label={t('Price (empty = default)')} error={errors.price}>
            <Input type="number" min="0" value={form.price} onChange={set('price')} />
          </Field>
        </div>
        {!slot && (
          <Field label={t('Repeat weekly')} hint={t('Creates the same slot for the following weeks.')}>
            <Select value={form.repeat_weeks} onChange={set('repeat_weeks')}>
              {[0, 1, 2, 3, 4, 6, 8, 12].map((n) => (
                <option key={n} value={n}>
                  {n === 0 ? t('Do not repeat') : t('{n} more weeks', { n })}
                </option>
              ))}
            </Select>
          </Field>
        )}
        {slot?.booked_count > 0 && <Alert tone="warning">{t('This slot has bookings. Changing the time notifies the athletes.')}</Alert>}
      </div>
    </Modal>
  )
}

export default function Slots() {
  const { user } = useAuth()
  const { t, dateTime, time, money } = usePrefs()
  const { toast } = useNotify()
  const [scope, setScope] = useState('upcoming')
  const { data, loading, error, reload } = useApi('/slots', { scope })
  const gyms = useApi(user.role === 'gym_owner' ? '/owner/gyms' : null)
  const [editing, setEditing] = useState(null)
  const list = data?.data || []
  const blocked = user.profile?.certification_status && user.profile.certification_status !== 'approved'
  const noGym = user.role === 'gym_owner' && gyms.data && gyms.data.data.length === 0

  const remove = async (s) => {
    const msg = s.booked_count ? t('Delete this slot? Its {n} bookings will be cancelled and refunded.', { n: s.booked_count }) : t('Delete this slot?')
    if (!window.confirm(msg)) return
    try {
      await api.delete(`/slots/${s.slot_id}`)
      toast(t('Slot deleted.'))
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  return (
    <Page
      eyebrow={t('SCHEDULE')}
      title={t('Availability')}
      subtitle={t('Publish the times athletes can book. Online slots run as video sessions.')}
      actions={
        <Button onClick={() => setEditing('new')} disabled={blocked || noGym}>
          + {t('Add slot')}
        </Button>
      }
    >
      {blocked && (
        <Alert tone="warning">
          {t('Your certificate must be approved before you can publish slots.')} <Link to="/verification" className="link-btn">{t('Go to verification')}</Link>
        </Alert>
      )}
      {noGym && (
        <Alert tone="info">
          {t('Add a gym first.')} <Link to="/gyms" className="link-btn">{t('My Gyms')}</Link>
        </Alert>
      )}
      <Tabs
        tabs={[
          { key: 'upcoming', label: t('Upcoming') },
          { key: 'past', label: t('Past') },
        ]}
        value={scope}
        onChange={setScope}
      />
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="▤" title={t('No slots')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('When')}</th>
                  <th>{t('Mode')}</th>
                  <th>{t('Booked')}</th>
                  <th>{t('Price')}</th>
                  <th>{t('Status')}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((s) => (
                  <tr key={s.slot_id}>
                    <td>
                      {dateTime(s.start_time)} – {time(s.end_time)}
                      {user.role === 'gym_owner' && <div className="muted small">{s.provider_name}</div>}
                    </td>
                    <td>
                      <Badge tone={s.session_mode === 'online' ? 'blue' : 'gray'}>{t(s.session_mode === 'online' ? 'Online' : 'In person')}</Badge>
                    </td>
                    <td>
                      {s.booked_count}/{s.capacity}
                      {s.attendees?.length > 0 && <div className="muted small">{s.attendees.map((a) => a.name).join(', ')}</div>}
                    </td>
                    <td>{money(s.price)}</td>
                    <td>
                      <StatusBadge status={s.status} />
                    </td>
                    <td className="end nowrap">
                      {scope === 'upcoming' && !blocked && (
                        <>
                          <Button size="sm" variant="subtle" onClick={() => setEditing(s)}>
                            {t('Edit')}
                          </Button>
                          <Button size="sm" variant="subtle" onClick={() => remove(s)}>
                            ✕
                          </Button>
                        </>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      {editing && <SlotForm slot={editing === 'new' ? null : editing} gyms={gyms.data?.data || []} onClose={() => setEditing(null)} onSaved={reload} />}
    </Page>
  )
}
