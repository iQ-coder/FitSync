import { useState } from 'react'
import { useApi, useInterval } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { BookSlotModal } from './Checkout'
import { Alert, Button, Card } from './ui'

/** Full sessions the athlete waits for; a seat held for them comes first. Hidden when there are none. */
export default function WaitingCard({ onBooked }) {
  const { t, dateTime, time } = usePrefs()
  const { data, reload } = useApi('/waiting-list')
  const [picked, setPicked] = useState(null)
  useInterval(reload, 60000)
  const list = data?.data || []

  if (!list.length && !picked) return null

  return (
    <Card title={t('Waiting list')}>
      <div className="stack">
        {list.map(({ slot, status, position, offer_expires_at }) => (
          <Alert key={slot.slot_id} tone={status === 'offered' ? 'success' : 'info'}>
            <div className="waiting-row">
              <div>
                <strong>{slot.title ? `${slot.title} · ${slot.provider_name}` : slot.provider_name}</strong>
                <div className="small">{dateTime(slot.start_time)}</div>
                <div className="small">
                  {status === 'offered'
                    ? t('A seat is free. It is held for you until {time}.', { time: time(offer_expires_at) })
                    : t('You are number {n} on the waiting list.', { n: position })}
                </div>
              </div>
              <Button size="sm" variant={status === 'offered' ? undefined : 'ghost'} onClick={() => setPicked(slot)}>
                {t(status === 'offered' ? 'Book your seat' : 'Change')}
              </Button>
            </div>
          </Alert>
        ))}
      </div>
      {picked && <BookSlotModal slot={picked} onClose={() => setPicked(null)} onBooked={() => { reload(); onBooked?.() }} onQueue={reload} />}
    </Card>
  )
}
