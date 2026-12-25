import { useState } from 'react'
import api, { API_BASE, downloadFile, errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { navigate } from '../lib/router'
import CheckInQr from './CheckInQr'
import { VipBadge } from './Vip'
import { Badge, Button, Field, Modal, StarInput, StatusBadge, Textarea } from './ui'

const TYPE_ICONS = { training: '🏋', consultation: '◉', gym_session: '⌂' }

export default function BookingCard({ booking, onChange, compact }) {
  const { user } = useAuth()
  const { t, dateTime, time, money } = usePrefs()
  const { toast } = useNotify()
  const [busy, setBusy] = useState(null)
  const [reviewOpen, setReviewOpen] = useState(false)
  const [rejectOpen, setRejectOpen] = useState(false)
  const [cancelOpen, setCancelOpen] = useState(false)
  const [qrOpen, setQrOpen] = useState(false)
  const [rating, setRating] = useState(5)
  const [text, setText] = useState('')

  const isAthlete = user?.role === 'athlete'
  const b = booking
  const otherName = isAthlete ? b.provider_name : b.athlete?.name
  const otherUserId = isAthlete ? b.provider_user_id : b.athlete?.user_id
  const active = ['pending', 'confirmed'].includes(b.status)
  const started = new Date(b.scheduled_at) <= new Date()
  const ended = new Date(b.ends_at) < new Date()

  const cancelNote = () => {
    const c = b.cancellation
    if (!c) return null
    const amount = money(b.payment.amount)
    if (!isAthlete) return t('The athlete gets the full {amount} back.', { amount })
    if (c.refund_now >= b.payment.amount) return t('You get the full {amount} back.', { amount })
    return t('This session starts in less than {hours} hours, so you get {refund} back out of {amount}.', { hours: c.free_hours, refund: money(c.refund_now), amount })
  }

  // Saved as a file inside the app: opening the link in a new tab left the installed app on a bare file page.
  const addToCalendar = async () => {
    setBusy('calendar')
    try {
      await downloadFile(new URL(API_BASE, window.location.href).origin + b.calendar_url, `fitsync-session-${b.booking_id}.ics`)
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
    }
  }

  const act = async (key, fn, success) => {
    setBusy(key)
    try {
      const res = await fn()
      if (success) toast(t(success))
      onChange?.()
      return res
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
      if (e.response?.status === 409) onChange?.() // the booking changed meanwhile
      return null
    } finally {
      setBusy(null)
    }
  }

  const mark = (came) => act(came ? 'came' : 'missed', () => api.put(`/bookings/${b.booking_id}/attendance`, { came }), 'Attendance saved.')

  const join = async () => {
    setBusy('join')
    try {
      const res = await api.post(`/bookings/${b.booking_id}/join`)
      window.open(res.data.meeting_link, '_blank', 'noopener')
      onChange?.()
    } catch (e) {
      if (e.response?.status === 423) {
        toast(t('The session has not started yet. You can join from {time}.', { time: time(e.response.data.opens_at) }), 'info')
      } else {
        toast(t(errorMessage(e)), 'error')
      }
    } finally {
      setBusy(null)
    }
  }

  const fallback = async () => {
    const res = await act('chat', () => api.post(`/bookings/${b.booking_id}/fallback-chat`))
    if (res) navigate(`/messages?user=${res.data.chat_user_id}`)
  }

  return (
    <div className={`booking ${compact ? 'booking-compact' : ''}`}>
      <div className="booking-icon">{b.class_title ? '▤' : TYPE_ICONS[b.session_type] || '◷'}</div>
      <div className="booking-main">
        <div className="booking-title">
          <strong>{b.class_title ? `${b.class_title} · ${otherName}` : otherName}</strong>
          <StatusBadge status={b.status} />
          <Badge tone={b.session_mode === 'online' ? 'blue' : 'gray'}>{t(b.session_mode === 'online' ? 'Online' : 'In person')}</Badge>
          {b.price_type === 'vip' && <VipBadge />}
          {b.price_type === 'member' && <Badge tone="green">{t('Member')}</Badge>}
          {b.attendance && <Badge tone={b.attendance === 'attended' ? 'green' : 'red'}>{t(b.attendance === 'attended' ? 'Attended' : 'Missed')}</Badge>}
          {b.fallback_to_chat && <Badge tone="yellow">{t('Continued in chat')}</Badge>}
        </div>
        <div className="booking-meta">
          <span>
            {dateTime(b.scheduled_at)} – {time(b.ends_at)}
          </span>
          <span>{t(b.class_title ? 'Class' : b.session_type === 'consultation' ? 'Consultation' : b.session_type === 'gym_session' ? 'Gym session' : 'Training session')}</span>
          {!compact && (
            <span>
              {b.price > 0 ? money(b.price) : t('Free')}
              {b.price > 0 && b.payment && (
                <>
                  {' · '}
                  {t(b.payment.method === 'card' ? 'Card' : 'Pay on arrival')} · <StatusBadge status={b.payment.status} />
                </>
              )}
            </span>
          )}
          {!compact && b.payment?.refunded_amount > 0 && <span>{t('Refunded: {amount}', { amount: money(b.payment.refunded_amount) })}</span>}
          {!compact && isAthlete && b.cancellation && (
            <span>
              {b.cancellation.moved
                ? t('The time was changed, so you can cancel for free.')
                : b.cancellation.refund_now >= b.payment.amount
                  ? t('Free cancellation until {time}', { time: dateTime(b.cancellation.free_until) })
                  : t('If you cancel now you get {amount} back', { amount: money(b.cancellation.refund_now) })}
            </span>
          )}
          {active && b.room && <span>{t('Room')}: {b.room}</span>}
          {active && isAthlete && b.what_to_bring && <span>{t('Bring')}: {b.what_to_bring}</span>}
          {active && b.history?.missed > 0 && <span>{t('Missed {n} of {total} sessions with you', { n: b.history.missed, total: b.history.missed + b.history.came })}</span>}
          {b.cancel_reason && <span className="muted">“{b.cancel_reason}”</span>}
        </div>
      </div>

      {!compact && (
        <div className="booking-actions">
          {b.session_mode === 'online' && b.status === 'confirmed' && !ended && (
            <Button size="sm" onClick={join} busy={busy === 'join'}>
              {t(b.started_at ? 'Rejoin video' : 'Join video')}
            </Button>
          )}
          {b.session_mode === 'online' && b.status === 'confirmed' && b.started_at && !ended && (
            <Button size="sm" variant="ghost" onClick={fallback} busy={busy === 'chat'}>
              {t('Video failed? Use chat')}
            </Button>
          )}

          {!isAthlete && b.status === 'pending' && (
            <>
              <Button size="sm" onClick={() => act('accept', () => api.post(`/bookings/${b.booking_id}/accept`), 'Booking accepted.')} busy={busy === 'accept'}>
                {t('Accept')}
              </Button>
              <Button size="sm" variant="ghost" onClick={() => setRejectOpen(true)}>
                {t('Reject')}
              </Button>
            </>
          )}
          {!isAthlete && b.payment?.method === 'cash' && b.payment?.status === 'pending' && ['confirmed', 'completed'].includes(b.status) && (
            <Button size="sm" variant="ghost" onClick={() => act('paid', () => api.post(`/bookings/${b.booking_id}/mark-paid`), 'Payment recorded and invoice issued.')} busy={busy === 'paid'}>
              {t('Mark cash received')}
            </Button>
          )}
          {!isAthlete && b.can_mark_attendance && !b.attendance && (
            <>
              <Button size="sm" onClick={() => mark(true)} busy={busy === 'came'}>{t('Came')}</Button>
              <Button size="sm" variant="ghost" onClick={() => mark(false)} busy={busy === 'missed'}>{t("Didn't come")}</Button>
            </>
          )}

          {isAthlete && b.can_check_in && (
            <Button size="sm" onClick={() => setQrOpen(true)}>⌗ {t('Check-in QR')}</Button>
          )}
          {isAthlete && b.can_review && (
            <Button size="sm" onClick={() => setReviewOpen(true)}>
              {t('Rate session')}
            </Button>
          )}
          {b.calendar_url && (
            <Button variant="subtle" size="sm" onClick={addToCalendar} busy={busy === 'calendar'}>
              {t('Add to calendar')}
            </Button>
          )}
          {otherUserId && (
            <Button size="sm" variant="subtle" onClick={() => navigate(`/messages?user=${otherUserId}`)}>
              {t('Message')}
            </Button>
          )}
          {active && !started && (
            <Button size="sm" variant="danger" onClick={() => setCancelOpen(true)}>
              {t('Cancel')}
            </Button>
          )}
        </div>
      )}

      <Modal open={qrOpen && Boolean(b.can_check_in)} title={t('Check-in QR')} onClose={() => { setQrOpen(false); onChange?.() }}>
        <div className="stack">
          <p className="muted m0 center">{t('Show this code when you arrive. It works from one hour before the session.')}</p>
          <CheckInQr hint="Refreshes in {s}s" />
        </div>
      </Modal>

      <Modal
        open={reviewOpen}
        title={t('Rate your session')}
        onClose={() => setReviewOpen(false)}
        footer={
          <Button
            busy={busy === 'review'}
            onClick={async () => {
              const res = await act('review', () => api.post('/reviews', { booking_id: b.booking_id, rating, comment: text || null }), 'Thank you for your review!')
              if (res) setReviewOpen(false)
            }}
          >
            {t('Submit review')}
          </Button>
        }
      >
        <div className="stack">
          <StarInput value={rating} onChange={setRating} />
          <Field label={t('Comment (optional)')}>
            <Textarea value={text} onChange={(e) => setText(e.target.value)} maxLength={1000} />
          </Field>
        </div>
      </Modal>

      <ReasonModal
        open={rejectOpen}
        title={t('Reject booking')}
        label={t('Reason (shown to the athlete)')}
        confirm={t('Reject')}
        busy={busy === 'reject'}
        onClose={() => setRejectOpen(false)}
        onConfirm={async (reason) => {
          const res = await act('reject', () => api.post(`/bookings/${b.booking_id}/reject`, { reason: reason || null }), 'Booking rejected.')
          if (res) setRejectOpen(false)
        }}
      />

      <ReasonModal
        open={cancelOpen}
        title={t('Cancel booking')}
        label={t('Reason (optional)')}
        confirm={t('Cancel booking')}
        note={cancelNote()}
        busy={busy === 'cancel'}
        onClose={() => setCancelOpen(false)}
        onConfirm={async (reason) => {
          const res = await act('cancel', () => api.post(`/bookings/${b.booking_id}/cancel`, { reason: reason || null, expected_refund: isAthlete ? b.cancellation?.refund_now : undefined }))
          if (!res) return
          toast(t(res.data.message))
          setCancelOpen(false)
        }}
      />
    </div>
  )
}

function ReasonModal({ open, title, label, confirm, note, busy, onClose, onConfirm }) {
  const [reason, setReason] = useState('')
  return (
    <Modal
      open={open}
      title={title}
      onClose={onClose}
      footer={
        <Button variant="danger" busy={busy} onClick={() => onConfirm(reason.trim())}>
          {confirm}
        </Button>
      }
    >
      <div className="stack">
        {note && <p className="muted">{note}</p>}
        <Field label={label}>
          <Textarea value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} />
        </Field>
      </div>
    </Modal>
  )
}
