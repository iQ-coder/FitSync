import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Alert, Avatar, Button, Card, Modal } from './ui'

/** Which trainers may see the athlete's data. `requestsOnly` shows just the ones waiting for an answer. */
export default function TrainerAccess({ requestsOnly = false }) {
  const { t, date } = usePrefs()
  const { toast } = useNotify()
  const { data, error, reload } = useApi('/my-trainers')
  const [busy, setBusy] = useState(null)
  const [stopping, setStopping] = useState(null)
  const all = data?.data || []
  const list = requestsOnly ? all.filter((x) => x.status === 'pending') : all

  const run = async (trainer, accept) => {
    setBusy(trainer.trainer_id)
    try {
      const url = `/my-trainers/${trainer.trainer_id}`
      const res = accept ? await api.post(`${url}/accept`) : await api.delete(url)
      toast(t(res.data.message))
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
      setStopping(null)
      reload()
    }
  }

  if (requestsOnly && !list.length) return null

  return (
    <Card
      title={t(requestsOnly ? 'A trainer wants to add you' : 'Trainers who can see my data')}
      subtitle={t('Trainers you accept or book can see your profile, email, health notes, weight, measurements and workouts. They cannot see your progress photos or meals.')}
    >
      {error && <Alert tone="error">{t(error)}</Alert>}
      {data && !list.length && <p className="muted m0">{t('No trainer can see your data.')}</p>}
      <div className="stack">
        {list.map((x) => (
          <div key={x.trainer_id} className="trainer-access">
            <Avatar name={x.name} size={38} />
            <div className="trainer-access-name">
              <strong>{x.name}</strong>
              <span className="muted small">
                {x.specialty ? `${x.specialty} · ` : ''}
                {t(x.status === 'pending' ? 'Asked on {date}' : 'Since {date}', { date: date(x.since) })}
              </span>
            </div>
            <div className="row gap-sm">
              {x.status === 'pending' ? (
                <>
                  <Button size="sm" busy={busy === x.trainer_id} onClick={() => run(x, true)}>{t('Accept')}</Button>
                  <Button size="sm" variant="ghost" disabled={busy === x.trainer_id} onClick={() => run(x, false)}>{t('Decline')}</Button>
                </>
              ) : (
                <Button size="sm" variant="ghost" onClick={() => setStopping(x)}>{t('Stop sharing')}</Button>
              )}
            </div>
          </div>
        ))}
      </div>
      <Modal
        open={Boolean(stopping)}
        title={t('Stop sharing with {name}?', { name: stopping?.name })}
        onClose={() => setStopping(null)}
        footer={<Button busy={busy !== null} onClick={() => run(stopping, false)}>{t('Stop sharing')}</Button>}
      >
        <p className="m0">{t('They will no longer see your data or change your plan. You keep the plan and your workouts. Booking them again shares your data again.')}</p>
      </Modal>
    </Card>
  )
}
