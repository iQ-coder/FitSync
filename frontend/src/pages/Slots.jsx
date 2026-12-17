import { useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { TIMEZONE, dayKey, shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { CLASS_TYPES, LEVELS } from '../lib/classes'
import { Alert, Badge, Button, Card, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select, StatusBadge, Tabs, Textarea } from '../components/ui'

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
    member_price: slot?.member_price ?? '',
    repeat_weeks: 0,
    gym_id: slot?.gym_id || gyms?.[0]?.gym_id || '',
    title: slot?.title || '',
    class_type: slot?.class_type || 'yoga',
    level: slot?.level || 'all',
    description: slot?.description || '',
    room: slot?.room || '',
    what_to_bring: slot?.what_to_bring || '',
    coach_trainer_id: slot?.coach_trainer_id || '',
  })
  const [isClass, setIsClass] = useState(Boolean(slot?.title))
  const trainers = useApi(isOwner && isClass && form.gym_id ? `/owner/gyms/${form.gym_id}/trainers` : null)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const submit = async () => {
    if (isClass && !form.title.trim()) return setErrors({ title: t('Give the class a name.') })
    setBusy(true)
    setErrors({})
    const payload = {
      title: isClass ? form.title.trim() : null,
      ...(isClass
        ? {
            class_type: form.class_type,
            level: form.level,
            description: form.description.trim() || null,
            room: form.room.trim() || null,
            what_to_bring: form.what_to_bring.trim() || null,
            coach_trainer_id: Number(form.coach_trainer_id) || null,
          }
        : {}),
      start_time: toIso(form.date, form.start),
      end_time: toIso(form.date, form.end),
      session_mode: isOwner ? 'in_person' : form.session_mode,
      capacity: Number(form.capacity),
      price: form.price === '' ? null : Number(form.price),
      ...(isOwner ? { member_price: isClass && form.member_price !== '' ? Number(form.member_price) : null } : {}),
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
        <label className="check-row">
          <input type="checkbox" checked={isClass} onChange={(e) => setIsClass(e.target.checked)} />
          <span>{t('This is a class (shown on the class timetable)')}</span>
        </label>
        {isClass && (
          <>
            {isOwner && (
              <Field label={t('Price for members')} hint={t('Empty = members pay the normal price. 0 = free for members. VIP members never pay for classes.')} error={errors.member_price}>
                <Input type="number" min="0" value={form.member_price} onChange={set('member_price')} />
              </Field>
            )}
            <div className="grid grid-3">
              <Field label={t('Class name')} error={errors.title}>
                <Input value={form.title} onChange={set('title')} maxLength={80} placeholder={t('e.g. Morning Yoga')} />
              </Field>
              <Field label={t('Type')} error={errors.class_type}>
                <Select value={form.class_type} onChange={set('class_type')}>
                  {Object.entries(CLASS_TYPES).map(([k, c]) => (
                    <option key={k} value={k}>{t(c.label)}</option>
                  ))}
                </Select>
              </Field>
              <Field label={t('Level')} error={errors.level}>
                <Select value={form.level} onChange={set('level')}>
                  {Object.entries(LEVELS).map(([k, l]) => (
                    <option key={k} value={k}>{t(l)}</option>
                  ))}
                </Select>
              </Field>
              {isOwner && (
                <Field label={t('Coach')} error={errors.coach_trainer_id}>
                  <Select value={form.coach_trainer_id} onChange={set('coach_trainer_id')}>
                    <option value="">{t('Not chosen')}</option>
                    {(trainers.data?.data || []).filter((x) => x.certification_status === 'approved').map((x) => (
                      <option key={x.id} value={x.id}>{x.name}</option>
                    ))}
                  </Select>
                </Field>
              )}
              <Field label={t('Room')} error={errors.room}>
                <Input value={form.room} onChange={set('room')} maxLength={60} />
              </Field>
              <Field label={t('What to bring')} error={errors.what_to_bring}>
                <Input value={form.what_to_bring} onChange={set('what_to_bring')} maxLength={150} placeholder={t('e.g. mat, towel')} />
              </Field>
            </div>
            <Field label={t('Description')} error={errors.description}>
              <Textarea value={form.description} onChange={set('description')} maxLength={500} />
            </Field>
          </>
        )}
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
        {slot?.booked_count > 0 && <Alert tone="warning">{t('This slot has bookings. Changing the time notifies the athletes, and they can then cancel for free.')}</Alert>}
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
                      {s.title && <div><strong>{s.title}</strong>{s.coach_name && s.gym_id && <span className="muted small"> · {s.coach_name}</span>}</div>}
                      {dateTime(s.start_time)} – {time(s.end_time)}
                      {user.role === 'gym_owner' && <div className="muted small">{s.provider_name}</div>}
                    </td>
                    <td>
                      <Badge tone={s.session_mode === 'online' ? 'blue' : 'gray'}>{t(s.session_mode === 'online' ? 'Online' : 'In person')}</Badge>
                    </td>
                    <td>
                      {s.booked_count}/{s.capacity}
                      {s.attendees?.length > 0 && <div className="muted small">{s.attendees.map((a) => a.name).join(', ')}</div>}
                      {s.held_count > 0 && <div className="muted small">{t('Held for the waiting list: {n}', { n: s.held_count })}</div>}
                      {s.waiting_count > 0 && <div className="muted small">{t('Waiting: {n}', { n: s.waiting_count })}</div>}
                    </td>
                    <td>
                      {money(s.price)}
                      {s.member_price !== null && <div className="muted small">{t('Members')}: {s.member_price > 0 ? money(s.member_price) : t('Free')}</div>}
                    </td>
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
