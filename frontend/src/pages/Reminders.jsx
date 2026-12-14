import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { todayISO, usePrefs } from '../lib/prefs'
import { Badge, Button, Card, DAYS, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select } from '../components/ui'

const TYPES = { workout: '🏋', supplement: '⌗', meal: '◉', custom: '⏰' }
const empty = { title: '', reminder_type: 'custom', remind_time: '08:00', recurrence: 'daily', remind_date: todayISO(), day_of_week: 1 }

export default function Reminders() {
  const { t, date } = usePrefs()
  const { toast } = useNotify()
  const { data, loading, error, reload } = useApi('/reminders')
  const [form, setForm] = useState(null)
  const [busy, setBusy] = useState(false)
  const [perm, setPerm] = useState(() => ('Notification' in window ? Notification.permission : 'unsupported'))
  const list = data?.data || []

  const save = async () => {
    setBusy(true)
    const payload = {
      title: form.title,
      reminder_type: form.reminder_type,
      remind_time: form.remind_time,
      recurrence: form.recurrence,
      remind_date: form.recurrence === 'once' ? form.remind_date : null,
      day_of_week: form.recurrence === 'weekly' ? Number(form.day_of_week) : null,
    }
    try {
      if (form.reminder_id) await api.put(`/reminders/${form.reminder_id}`, payload)
      else await api.post('/reminders', payload)
      toast(t('Reminder saved.'))
      setForm(null)
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const toggle = async (r) => {
    try {
      await api.put(`/reminders/${r.reminder_id}`, { is_active: !r.is_active })
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  const remove = async (r) => {
    if (!window.confirm(t('Delete this reminder?'))) return
    try {
      await api.delete(`/reminders/${r.reminder_id}`)
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  const schedule = (r) =>
    r.recurrence === 'daily' ? t('Every day') : r.recurrence === 'weekly' ? t('Every {day}', { day: t(DAYS[(r.day_of_week || 1) - 1]) }) : date(r.remind_date)

  return (
    <Page
      eyebrow={t('STAY ON TRACK')}
      title={t('Reminders')}
      subtitle={t('Workout, meal and supplement reminders. Plan reminders are added automatically by your coach.')}
      actions={<Button onClick={() => setForm({ ...empty })}>+ {t('New reminder')}</Button>}
    >
      {perm === 'default' && (
        <div className="alert alert-info">
          {t('Allow browser notifications to get reminders even when FitSync is in the background.')}{' '}
          <button type="button" className="link-btn" onClick={() => Notification.requestPermission().then(setPerm)}>
            {t('Enable notifications')}
          </button>
        </div>
      )}
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="⏰" title={t('No reminders yet')} />
        ) : (
          <div className="list">
            {list.map((r) => (
              <div key={r.reminder_id} className={`reminder ${r.is_active ? '' : 'off'}`}>
                <span className="reminder-icon">{TYPES[r.reminder_type]}</span>
                <div className="grow">
                  <strong>{r.title}</strong>
                  <div className="muted small">
                    {r.remind_time} · {schedule(r)}
                    {r.nutrition_plan_id && <Badge tone="blue">{t('From diet plan')}</Badge>}
                  </div>
                </div>
                <label className="switch" title={t(r.is_active ? 'On' : 'Off')}>
                  <input type="checkbox" checked={r.is_active} onChange={() => toggle(r)} />
                  <span />
                </label>
                <Button size="sm" variant="subtle" onClick={() => setForm({ ...empty, ...r, remind_date: r.remind_date || todayISO(), day_of_week: r.day_of_week || 1 })}>
                  {t('Edit')}
                </Button>
                <Button size="sm" variant="subtle" onClick={() => remove(r)}>
                  ✕
                </Button>
              </div>
            ))}
          </div>
        )}
      </Card>

      <Modal open={Boolean(form)} title={t(form?.reminder_id ? 'Edit reminder' : 'New reminder')} onClose={() => setForm(null)} footer={<Button onClick={save} busy={busy}>{t('Save')}</Button>}>
        {form && (
          <div className="stack">
            <Field label={t('Title')}>
              <Input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} maxLength={150} placeholder={t('e.g. Take creatine')} />
            </Field>
            <div className="grid grid-2">
              <Field label={t('Type')}>
                <Select value={form.reminder_type} onChange={(e) => setForm({ ...form, reminder_type: e.target.value })}>
                  <option value="workout">{t('Workout')}</option>
                  <option value="meal">{t('Meal')}</option>
                  <option value="supplement">{t('Supplement')}</option>
                  <option value="custom">{t('Other')}</option>
                </Select>
              </Field>
              <Field label={t('Time')}>
                <Input type="time" value={form.remind_time} onChange={(e) => setForm({ ...form, remind_time: e.target.value })} />
              </Field>
            </div>
            <Field label={t('Repeat')}>
              <Select value={form.recurrence} onChange={(e) => setForm({ ...form, recurrence: e.target.value })}>
                <option value="daily">{t('Every day')}</option>
                <option value="weekly">{t('Weekly')}</option>
                <option value="once">{t('Once')}</option>
              </Select>
            </Field>
            {form.recurrence === 'once' && (
              <Field label={t('Date')}>
                <Input type="date" min={todayISO()} value={form.remind_date} onChange={(e) => setForm({ ...form, remind_date: e.target.value })} />
              </Field>
            )}
            {form.recurrence === 'weekly' && (
              <Field label={t('Day')}>
                <Select value={form.day_of_week} onChange={(e) => setForm({ ...form, day_of_week: e.target.value })}>
                  {DAYS.map((d, i) => (
                    <option key={d} value={i + 1}>
                      {t(d)}
                    </option>
                  ))}
                </Select>
              </Field>
            )}
          </div>
        )}
      </Modal>
    </Page>
  )
}
