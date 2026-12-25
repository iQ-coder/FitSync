import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import SessionCheckIn from '../components/SessionCheckIn'
import { VipBadge } from '../components/Vip'
import { Avatar, Badge, Button, Card, Empty, ErrorBox, Loader, Page } from '../components/ui'

const TYPES = { training: 'Training session', consultation: 'Consultation', gym_session: 'Gym session' }

/** Providers mark who came to their sessions of the last two weeks. */
export default function Attendance() {
  const { t, dateTime, time } = usePrefs()
  const { toast } = useNotify()
  const { user } = useAuth()
  const { data, loading, error, reload } = useApi('/session-attendance')
  const [busy, setBusy] = useState(null)
  const sessions = data?.sessions || []
  const people = data?.people || []

  const save = async (key, request) => {
    setBusy(key)
    try {
      const res = await request()
      await reload()
      toast(t(res.data.message))
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
    }
  }
  const mark = (p, came) => save(`${p.booking_id}${came}`, () => api.put(`/bookings/${p.booking_id}/attendance`, { came }))

  return (
    <Page
      eyebrow={t('SESSION MANAGEMENT')}
      title={t('Attendance')}
      subtitle={t('Mark who came to your sessions. You can change it for two weeks after the session.')}
      actions={user.role === 'trainer' && <SessionCheckIn onCheckedIn={reload} />}
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data && <Loader />}
      {data && (
        <div className="grid grid-2-1">
          <div className="stack">
            {!sessions.length && (
              <Card>
                <Empty icon="☑" title={t('No sessions to mark')} text={t('Booked sessions appear here when they start.')} />
              </Card>
            )}
            {sessions.map((s) => (
              <Card
                key={s.slot_id}
                title={s.title || t(TYPES[s.session_type])}
                subtitle={[`${dateTime(s.start_time)} – ${time(s.end_time)}`, s.gym_name, s.coach_name].filter(Boolean).join(' · ')}
                action={
                  s.to_mark > 1 && (
                    <Button size="sm" variant="ghost" busy={busy === `all${s.slot_id}`} onClick={() => save(`all${s.slot_id}`, () => api.post(`/slots/${s.slot_id}/attendance/all`))}>
                      {t(s.to_mark === s.people.length ? 'Everyone came' : 'The rest came')}
                    </Button>
                  )
                }
              >
                {s.people.map((p) => (
                  <div key={p.booking_id} className="attendance-person">
                    <Avatar name={p.name} src={p.photo_url} size={32} />
                    <strong>{p.name} {p.price_type === 'vip' && <VipBadge />}</strong>
                    <div className="row gap-sm">
                      {/* The saved answer is a label, not a button: only the other one can still be chosen. */}
                      {p.attendance === 'attended' ? (
                        <Badge tone="green">✓ {t(p.checked_in ? 'Came · QR scanned' : 'Came')}</Badge>
                      ) : (
                        <Button size="sm" variant="subtle" busy={busy === `${p.booking_id}true`} onClick={() => mark(p, true)}>
                          {t(p.attendance ? 'Change to “Came”' : 'Came')}
                        </Button>
                      )}
                      {p.attendance === 'missed' ? (
                        <Badge tone="red">✕ {t("Didn't come")}</Badge>
                      ) : (
                        <Button size="sm" variant="subtle" busy={busy === `${p.booking_id}false`} onClick={() => mark(p, false)}>
                          {t(p.attendance ? 'Change to “Didn’t come”' : "Didn't come")}
                        </Button>
                      )}
                    </div>
                  </div>
                ))}
              </Card>
            ))}
          </div>
          <Card title={t('Who misses sessions')} subtitle={t('Your sessions in the last 90 days.')}>
            {!people.length && <p className="muted m0">{t('Nothing is marked yet.')}</p>}
            {people.map((p) => (
              <div key={p.athlete_id} className="attendance-person">
                <strong>{p.name}</strong>
                <span className="muted small">{t('Came: {n}', { n: p.came })}</span>
                <Badge tone={p.missed ? 'red' : 'green'}>{t('Missed: {n}', { n: p.missed })}</Badge>
              </div>
            ))}
          </Card>
        </div>
      )}
    </Page>
  )
}
