import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { navigate } from '../lib/router'
import { Alert, Button, Field, Input, Loader, Modal } from './ui'
import { useApi } from '../lib/hooks'
import { MembershipType, SlotPrice } from './Vip'

const emptyCard = { name: '', number: '', expiry: '', cvc: '' }

function cardPayload(card) {
  const [mm, yy] = card.expiry.split('/').map((s) => s.trim())
  const year = Number(yy)
  return {
    name: card.name || null,
    number: card.number.replace(/\s+/g, ''),
    exp_month: Number(mm),
    exp_year: year < 100 ? 2000 + year : year,
    cvc: card.cvc,
  }
}

function formatNumber(value) {
  return value
    .replace(/\D/g, '')
    .slice(0, 19)
    .replace(/(.{4})/g, '$1 ')
    .trim()
}

function CardFields({ card, setCard }) {
  const { t } = usePrefs()
  return (
    <div className="stack">
      <Field label={t('Name on card')}>
        <Input value={card.name} onChange={(e) => setCard({ ...card, name: e.target.value })} autoComplete="cc-name" />
      </Field>
      <Field label={t('Card number')}>
        <Input
          value={card.number}
          onChange={(e) => setCard({ ...card, number: formatNumber(e.target.value) })}
          inputMode="numeric"
          autoComplete="cc-number"
          placeholder="4242 4242 4242 4242"
          required
        />
      </Field>
      <div className="grid grid-2">
        <Field label={t('Expiry (MM/YY)')}>
          <Input
            value={card.expiry}
            onChange={(e) => {
              const v = e.target.value.replace(/[^\d]/g, '').slice(0, 4)
              setCard({ ...card, expiry: v.length > 2 ? `${v.slice(0, 2)}/${v.slice(2)}` : v })
            }}
            placeholder="12/29"
            autoComplete="cc-exp"
            required
          />
        </Field>
        <Field label="CVC">
          <Input
            value={card.cvc}
            onChange={(e) => setCard({ ...card, cvc: e.target.value.replace(/\D/g, '').slice(0, 4) })}
            inputMode="numeric"
            autoComplete="cc-csc"
            placeholder="123"
            required
          />
        </Field>
      </div>
      <p className="muted small">🔒 {t('Test mode: use 4242 4242 4242 4242. Only the last 4 digits are stored.')}</p>
    </div>
  )
}

/** Card or pay-on-arrival selector. */
export function PaymentFields({ method, setMethod, card, setCard, cashLabel }) {
  const { t } = usePrefs()
  return (
    <div className="stack">
      <div className="pay-methods">
        <button type="button" className={`pay-method ${method === 'card' ? 'active' : ''}`} onClick={() => setMethod('card')}>
          <strong>💳 {t('Card')}</strong>
          <span>{t('Pay now, confirmed instantly')}</span>
        </button>
        <button type="button" className={`pay-method ${method === 'cash' ? 'active' : ''}`} onClick={() => setMethod('cash')}>
          <strong>💵 {t(cashLabel || 'Pay on arrival')}</strong>
          <span>{t('Reserve now, pay at the venue')}</span>
        </button>
      </div>
      {method === 'card' && <CardFields card={card} setCard={setCard} />}
    </div>
  )
}

/** Booking checkout for an availability slot (use case "Book Training & Payment"). */
export function BookSlotModal({ slot, providerName, onClose, onBooked, onQueue }) {
  const { t, dateTime, time, money } = usePrefs()
  const { toast } = useNotify()
  const [method, setMethod] = useState('card')
  const [card, setCard] = useState(emptyCard)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [alternatives, setAlternatives] = useState(null)
  const [clash, setClash] = useState(null)
  const [current, setCurrent] = useState(slot)

  const [full, setFull] = useState(slot.seats_left <= 0)
  const queue = useApi(full ? '/waiting-list' : null)
  const entry = queue.data?.data.find((e) => e.slot.slot_id === current.slot_id)
  const held = entry?.status === 'offered'
  const waitOnly = full && !held
  const free = current.price <= 0

  const changeQueue = async (method) => {
    setBusy(true)
    setError(null)
    try {
      const res = await api.request({ method, url: `/slots/${current.slot_id}/waiting-list` })
      toast(t(res.data.message))
      onQueue?.()
      onClose()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const submit = async () => {
    setBusy(true)
    setError(null)
    try {
      setClash(null)
      const res = await api.post('/bookings', {
        slot_id: current.slot_id,
        payment_method: free ? 'cash' : method,
        expected_price: current.price,
        ...(!free && method === 'card' ? { card: cardPayload(card) } : {}),
      })
      toast(t(res.data.message))
      onBooked?.(res.data.data)
      onClose()
      navigate('/bookings')
    } catch (e) {
      if (e.response?.status === 409 && e.response.data.alternatives) {
        setAlternatives(e.response.data.alternatives)
        setFull(true)
        queue.reload()
      }
      setClash(e.response?.data?.clash || null)
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      open
      title={t(slot.title ? 'Book class' : 'Book session')}
      onClose={onClose}
      footer={
        waitOnly ? (
          <Button onClick={() => changeQueue(entry ? 'delete' : 'post')} busy={busy} disabled={!queue.data} variant={entry ? 'ghost' : undefined}>
            {t(entry ? 'Leave the waiting list' : 'Join the waiting list')}
          </Button>
        ) : <Button onClick={submit} busy={busy}>
          {free ? t('Book for free') : method === 'card' ? t('Pay {amount}', { amount: money(current.price) }) : t('Send request')}
        </Button>
      }
    >
      <div className="stack">
        <div className="summary-box">
          <strong>{current.title ? `${current.title} · ${current.provider_name}` : providerName || current.provider_name}</strong>
          <span>
            {dateTime(current.start_time)} – {time(current.end_time)}
          </span>
          <span>
            {t(current.session_mode === 'online' ? 'Online (video)' : 'In person')}
          </span>
          <SlotPrice slot={current} />
          {current.what_to_bring && <span>{t('Bring')}: {current.what_to_bring}</span>}
        </div>
        {current.trainer_id && <p className="muted small m0">{t('Booking shares your profile, email, health notes, weight, measurements and workouts with this trainer. You can stop this in Settings.')}</p>}
        {current.nutritionist_id && <p className="muted small m0">{t('Booking shares your profile, email, health notes, weight and logged meals with this nutritionist. You can stop this in Settings.')}</p>}
        {held && <Alert tone="success">{t('This seat is held for you until {time}.', { time: time(entry.offer_expires_at) })}</Alert>}
        {waitOnly && !queue.data && (queue.error ? <Alert tone="error">{t(queue.error)}</Alert> : <Loader />)}
        {waitOnly && queue.data && (
          <Alert tone="info">
            {entry
              ? t('You are number {n} on the waiting list.', { n: entry.position })
              : t('This session is full. Join the waiting list: when a seat becomes free, we hold it for you and send you a notification. You pay only when you book it.')}
          </Alert>
        )}
        {!waitOnly && method === 'card' && current.price > 0 && current.cancellation && (
          <p className="muted small m0">
            {new Date(current.cancellation.free_until) > new Date()
              ? t('Free cancellation until {time}. After that you get {percent}% back.', { time: dateTime(current.cancellation.free_until), percent: current.cancellation.late_refund_percent })
              : t('This session starts in less than {hours} hours. If you cancel, you get {percent}% back.', { hours: current.cancellation.free_hours, percent: current.cancellation.late_refund_percent })}
          </p>
        )}
        {!waitOnly && !free && <PaymentFields method={method} setMethod={setMethod} card={card} setCard={setCard} />}
        {error && (
          <Alert tone="error">
            {t(error)}
            {clash && (
              <div>
                <strong>{clash.provider_name}</strong> · {dateTime(clash.scheduled_at)} – {time(clash.ends_at)}
              </div>
            )}
          </Alert>
        )}
        {alternatives && (
          <div className="stack">
            <strong>{t('Other available sessions')}</strong>
            {alternatives.length === 0 && <p className="muted">{t('No alternatives right now. Please try another day.')}</p>}
            {alternatives.map((a) => (
              <button
                type="button"
                key={a.slot_id}
                className="slot-pick"
                onClick={() => {
                  setCurrent(a)
                  setFull(false)
                  setAlternatives(null)
                  setError(null)
                }}
              >
                <strong>{a.title ? `${a.title} · ${a.provider_name}` : a.provider_name}</strong>
                <span>
                  {dateTime(a.start_time)} · {a.price > 0 ? money(a.price) : t('Free')} · {t('{n} seats left', { n: a.seats_left })}
                </span>
              </button>
            ))}
          </div>
        )}
      </div>
    </Modal>
  )
}

/** Standard to VIP: pay the difference for the days that are left. */
export function UpgradeModal({ membership: m, onClose, onDone }) {
  const { t, money, date } = usePrefs()
  const { toast } = useNotify()
  const [card, setCard] = useState(emptyCard)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  const submit = async () => {
    setBusy(true)
    setError(null)
    try {
      const res = await api.post(`/memberships/${m.membership_id}/upgrade`, { expected_price: m.upgrade_price, card: cardPayload(card) })
      toast(t(res.data.message))
      onDone()
      onClose()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open title={t('Upgrade to VIP')} onClose={onClose} footer={<Button onClick={submit} busy={busy}>{t('Pay {amount}', { amount: money(m.upgrade_price) })}</Button>}>
      <div className="stack">
        <div className="summary-box">
          <strong>{m.gym_name}</strong>
          <span>{t('VIP from today until {date}', { date: date(m.end_date) })}</span>
          <span>{money(m.upgrade_price)}</span>
        </div>
        <p className="muted small m0">{t('You pay only the price difference for the days that are left.')}</p>
        <CardFields card={card} setCard={setCard} />
        {error && <Alert tone="error">{t(error)}</Alert>}
      </div>
    </Modal>
  )
}

/** Gym membership purchase. */
export function MembershipModal({ gym, option, onClose, onDone }) {
  const { t, money } = usePrefs()
  const { toast } = useNotify()
  const [method, setMethod] = useState('card')
  const [card, setCard] = useState(emptyCard)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  if (!option) return null

  const submit = async () => {
    setBusy(true)
    setError(null)
    try {
      const res = await api.post('/memberships', {
        gym_id: gym.gym_id ?? gym.id,
        membership_type: option.membership_type,
        tier: option.tier,
        payment_method: method,
        ...(method === 'card' ? { card: cardPayload(card) } : {}),
      })
      toast(t(res.data.message))
      onDone?.()
      onClose()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      open
      title={t('Buy membership')}
      onClose={onClose}
      footer={
        <Button onClick={submit} busy={busy}>
          {method === 'card' ? t('Pay {amount}', { amount: money(option.price) }) : t('Reserve')}
        </Button>
      }
    >
      <div className="stack">
        <div className="summary-box">
          <strong>{gym.name}</strong>
          <span>
            <MembershipType membership={option} /> {option.months === 1 ? t('1 month') : t('{n} months', { n: option.months })}
          </span>
          <span>{money(option.price)}</span>
        </div>
        {gym.my_membership && <Alert tone="info">{t('You already have a membership here. The new one starts when it ends.')}</Alert>}
        <PaymentFields method={method} setMethod={setMethod} card={card} setCard={setCard} cashLabel="Pay at the desk" />
        {error && <Alert tone="error">{t(error)}</Alert>}
      </div>
    </Modal>
  )
}
