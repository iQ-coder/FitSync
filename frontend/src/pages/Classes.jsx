import { useState } from 'react'
import { useAuth } from '../lib/auth'
import { CLASS_TYPES, LEVELS } from '../lib/classes'
import { useApi } from '../lib/hooks'
import { dayKey, shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { BookSlotModal } from '../components/Checkout'
import { MemberOffer, SlotPrice } from '../components/Vip'
import { Badge, Button, Card, Empty, ErrorBox, Loader, Page, Select } from '../components/ui'

const WEEKS_AHEAD = 12

function ClassCard({ c, canBook, onPick }) {
  const { t, time } = usePrefs()
  const full = c.seats_left <= 0
  const type = CLASS_TYPES[c.class_type] || CLASS_TYPES.other
  return (
    <Card className="class-card">
      <div className="class-time">
        <strong>{time(c.start_time)}</strong>
        <span>{time(c.end_time)}</span>
      </div>
      <div className="class-main">
        <div className="booking-title">
          <strong>{type.icon} {c.title}</strong>
          <Badge tone="gray">{t(type.label)}</Badge>
          <Badge tone="blue">{t(LEVELS[c.level] || LEVELS.all)}</Badge>
        </div>
        <div className="booking-meta">
          {c.coach_name && <span>♙ {c.coach_name}</span>}
          {c.gym_id ? <Link to={`/gyms/${c.gym_id}`} className="link-btn">{c.provider_name}</Link> : null}
          <span>{c.session_mode === 'online' ? t('Online (video)') : [c.location && `📍 ${c.location}`, c.room].filter(Boolean).join(' · ')}</span>
        </div>
        {c.description && <p className="m0 small">{c.description}</p>}
        {c.what_to_bring && <p className="m0 muted small">{t('Bring')}: {c.what_to_bring}</p>}
      </div>
      <div className="class-book">
        <SlotPrice slot={c} />
        {canBook && <MemberOffer slot={c} />}
        <span className={`small ${full ? 'class-full' : 'muted'}`}>
          {full ? t('Full') : t('{n} of {total} seats left', { n: c.seats_left, total: c.capacity })}
        </span>
        {c.booked ? (
          <Link to="/bookings"><Badge tone="green">✓ {t('Booked')}</Badge></Link>
        ) : (
          canBook && (
            <Button size="sm" variant={full && c.waiting?.status !== 'offered' ? 'ghost' : undefined} onClick={() => onPick(c)}>
              {c.waiting?.status === 'offered'
                ? t('Book your seat')
                : c.waiting
                  ? t('Waiting: number {n}', { n: c.waiting.position })
                  : t(full ? 'Join the waiting list' : 'Book')}
            </Button>
          )
        )}
      </div>
    </Card>
  )
}

/** Seven days of classes, one day at a time. */
export default function Classes() {
  const { t, shortDate, weekday, date } = usePrefs()
  const { user } = useAuth()
  const today = todayISO()
  const [from, setFrom] = useState(today)
  const [picked, setPicked] = useState(null)
  const [type, setType] = useState('')
  const [level, setLevel] = useState('')
  const [place, setPlace] = useState('')
  const [slot, setSlot] = useState(null)
  const { data, loading, error, reload } = useApi('/classes', { from })

  const all = data?.from === from ? data.data : []
  const places = [...new Set(all.map((c) => c.provider_name))].sort()
  const types = Object.keys(CLASS_TYPES).filter((k) => all.some((c) => c.class_type === k))
  const shown = all.filter(
    (c) =>
      (!type || c.class_type === type) &&
      (!place || c.provider_name === place) &&
      // "All levels" suits everybody, so it stays in the list.
      (!level || c.level === level || c.level === 'all')
  )
  const days = Array.from({ length: 7 }, (_, i) => {
    const iso = shiftISO(from, i)
    return { iso, count: shown.filter((c) => dayKey(c.start_time) === iso).length }
  })
  // Until a day is tapped, open the first one that has something.
  const day = days.find((d) => d.iso === picked)?.iso || days.find((d) => d.count)?.iso || from
  const list = shown.filter((c) => dayKey(c.start_time) === day)
  const move = (n) => {
    setFrom(shiftISO(from, n))
    setPicked(null)
  }

  return (
    <Page
      eyebrow={t('TRAIN TOGETHER')}
      title={t('Classes')}
      subtitle={t('Group classes at FitSync gyms and with trainers.')}
      actions={
        <>
          <Button variant="ghost" size="sm" disabled={from <= today} onClick={() => move(-7)}>‹ {t('Week before')}</Button>
          <Button variant="ghost" size="sm" disabled={from >= shiftISO(today, WEEKS_AHEAD * 7)} onClick={() => move(7)}>{t('Next week')} ›</Button>
        </>
      }
    >
      <div className="day-strip" role="group" aria-label={t('Day')}>
        {days.map((d) => (
          <button type="button" key={d.iso} className={d.iso === day ? 'active' : ''} aria-pressed={d.iso === day} onClick={() => setPicked(d.iso)}>
            <span>{d.iso === today ? t('Today') : weekday(d.iso)}</span>
            <strong>{shortDate(d.iso)}</strong>
            <small>{d.count === 1 ? t('1 class') : d.count ? t('{n} classes', { n: d.count }) : '—'}</small>
          </button>
        ))}
      </div>
      <div className="class-filters">
        <Select aria-label={t('Type')} value={type} onChange={(e) => setType(e.target.value)}>
          <option value="">{t('All types')}</option>
          {types.map((k) => <option key={k} value={k}>{CLASS_TYPES[k].icon} {t(CLASS_TYPES[k].label)}</option>)}
        </Select>
        <Select aria-label={t('Level')} value={level} onChange={(e) => setLevel(e.target.value)}>
          <option value="">{t('Any level')}</option>
          {['beginner', 'intermediate', 'advanced'].map((k) => <option key={k} value={k}>{t(LEVELS[k])}</option>)}
        </Select>
        <Select aria-label={t('Place')} value={place} onChange={(e) => setPlace(e.target.value)}>
          <option value="">{t('All places')}</option>
          {places.map((p) => <option key={p} value={p}>{p}</option>)}
        </Select>
      </div>
      <ErrorBox message={error} onRetry={reload} />
      {loading && data?.from !== from ? (
        <Loader />
      ) : list.length === 0 ? (
        <Card><Empty icon="▤" title={t('No classes')} text={t(all.length ? 'Try another day or other filters.' : 'Nothing is planned this week. Try the next one.')} /></Card>
      ) : (
        <div className="stack">
          <p className="day-label m0">{weekday(day)} · {date(day)}</p>
          {list.map((c) => <ClassCard key={c.slot_id} c={c} canBook={user.role === 'athlete'} onPick={setSlot} />)}
        </div>
      )}
      {slot && <BookSlotModal slot={slot} onClose={() => setSlot(null)} onBooked={reload} onQueue={reload} />}
    </Page>
  )
}
