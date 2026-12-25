import { useState } from 'react'
import { useApi } from '../lib/hooks'
import { dayKey, usePrefs } from '../lib/prefs'
import { Link, useLocation, navigate } from '../lib/router'
import { useAuth } from '../lib/auth'
import { BookSlotModal, MembershipModal, UpgradeModal } from '../components/Checkout'
import { MemberOffer, MembershipType, Perks, SlotPrice } from '../components/Vip'
import NearbyGyms from './NearbyGyms'
import { Alert, Avatar, Badge, Button, Card, Empty, ErrorBox, Field, Input, Loader, Page, Select, Stars, Tabs } from '../components/ui'

const KINDS = {
  trainers: { url: '/trainers', label: 'Trainers', detail: '/trainers' },
  nutritionists: { url: '/nutritionists', label: 'Nutritionists', detail: '/nutritionists' },
  gyms: { url: '/gyms', label: 'Gyms', detail: '/gyms' },
  // Map of real gyms around the user (FitSync + OpenStreetMap).
  nearby: { url: null, label: 'Gyms near me' },
}

export default function Discover() {
  const { t, money } = usePrefs()
  const { query } = useLocation()
  const kind = KINDS[query.get('type')] ? query.get('type') : 'trainers'
  const [filters, setFilters] = useState({ q: '', location: '', specialty: '', min_rating: '', max_price: '', sort: 'rating' })
  const [applied, setApplied] = useState(filters)

  const params = Object.fromEntries(Object.entries(applied).filter(([, v]) => v !== ''))
  const { data, loading, error, reload } = useApi(KINDS[kind].url, params)
  const nearby = kind === 'nearby'
  const results = data?.data || []

  const set = (key) => (e) => setFilters({ ...filters, [key]: e.target.value })

  return (
    <Page eyebrow={t('FIND YOUR TEAM')} title={t('Discover')} subtitle={t('Search verified trainers, nutritionists and gyms near you.')}>
      <Tabs
        tabs={Object.entries(KINDS).map(([key, k]) => ({ key, label: t(k.label) }))}
        value={kind}
        onChange={(key) => navigate(`/discover?type=${key}`)}
      />

      {nearby ? (
        <NearbyGyms />
      ) : (
      <>

      <Card>
        <form
          className="filters"
          onSubmit={(e) => {
            e.preventDefault()
            setApplied(filters)
          }}
        >
          <Field label={t('Search')}>
            <Input value={filters.q} onChange={set('q')} placeholder={t('Name or keyword')} />
          </Field>
          <Field label={t('Location')}>
            <Input value={filters.location} onChange={set('location')} placeholder={t('e.g. Damascus')} />
          </Field>
          {kind !== 'gyms' && (
            <Field label={t('Specialty')}>
              <Input value={filters.specialty} onChange={set('specialty')} placeholder={t(kind === 'trainers' ? 'e.g. Strength' : 'e.g. Sports nutrition')} />
            </Field>
          )}
          <Field label={t('Min rating')}>
            <Select value={filters.min_rating} onChange={set('min_rating')}>
              <option value="">{t('Any')}</option>
              {[4.5, 4, 3, 2].map((r) => (
                <option key={r} value={r}>
                  {r}+ ★
                </option>
              ))}
            </Select>
          </Field>
          <Field label={t(kind === 'gyms' ? 'Max monthly price' : 'Max session price')}>
            <Input type="number" min="0" value={filters.max_price} onChange={set('max_price')} />
          </Field>
          <Field label={t('Sort by')}>
            <Select value={filters.sort} onChange={set('sort')}>
              <option value="rating">{t('Rating')}</option>
              <option value="price">{t('Price')}</option>
              {kind !== 'gyms' && <option value="experience">{t('Experience')}</option>}
            </Select>
          </Field>
          <Button type="submit">{t('Search')}</Button>
        </form>
      </Card>

      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : results.length === 0 ? (
        <Empty icon="⌕" title={t('No results')} text={t('Try other filters.')} />
      ) : (
        <div className="grid grid-3">
          {results.map((r) => (
            <Link key={r.id} to={`${KINDS[kind].detail}/${r.id}`} className="card result-card">
              <div className="row gap">
                <Avatar name={r.name} src={r.photo_url} size={48} />
                <div className="grow">
                  <div className="row gap-sm wrap">
                    <strong>{r.name}</strong>
                    {r.verified && <Badge tone="green">✓ {t('Verified')}</Badge>}
                  </div>
                  <span className="muted small">{r.specialty || r.location || ''}</span>
                </div>
              </div>
              <div className="row between">
                <Stars value={r.rating} count={r.reviews_count} />
                <strong>{money(kind === 'gyms' ? r.monthly_price : r.session_price)}</strong>
              </div>
              <div className="muted small">
                {r.location && <span>📍 {r.location}</span>}
                {kind !== 'gyms' && r.experience_years > 0 && <span> · {t('{n} years experience', { n: r.experience_years })}</span>}
                {kind === 'gyms' && <span> · {t('per month')}</span>}
              </div>
            </Link>
          ))}
        </div>
      )}
      </>
      )}
    </Page>
  )
}

function SlotList({ slots, onPick }) {
  const { t, date, time, weekday } = usePrefs()
  if (!slots?.length) return <Empty icon="▤" title={t('No open sessions')} text={t('Check again later or send a message.')} />

  const byDay = slots.reduce((acc, s) => {
    const key = dayKey(s.start_time)
    ;(acc[key] ||= []).push(s)
    return acc
  }, {})

  return (
    <div className="stack">
      {Object.entries(byDay).map(([day, list]) => (
        <div key={day}>
          <p className="day-label">
            {weekday(list[0].start_time)} · {date(list[0].start_time)}
          </p>
          <div className="slot-grid">
            {list.map((s) => (
              <button type="button" key={s.slot_id} className="slot" onClick={() => onPick(s)}>
                <strong>
                  {time(s.start_time)} – {time(s.end_time)}
                </strong>
                {s.title && <strong>{s.title}</strong>}
                <span>{t(s.session_mode === 'online' ? 'Online' : 'In person')}</span>
                <SlotPrice slot={s} />
                <MemberOffer slot={s} />
                <span>
                  {s.seats_left > 0 ? t('{n} left', { n: s.seats_left }) : t('Full')}
                </span>
                {s.seats_left <= 0 && <span>{t('Waiting list')} ›</span>}
              </button>
            ))}
          </div>
        </div>
      ))}
    </div>
  )
}

function Reviews({ reviews }) {
  const { t, date } = usePrefs()
  if (!reviews?.length) return <p className="muted">{t('No reviews yet.')}</p>
  return (
    <div className="list">
      {reviews.map((r) => (
        <div key={r.review_id} className="review">
          <div className="row between">
            <strong>{r.author}</strong>
            <Stars value={r.rating} />
          </div>
          {r.comment && <p>{r.comment}</p>}
          <small className="muted">{date(r.created_at)}</small>
        </div>
      ))}
    </div>
  )
}

export function ProviderDetail({ kind, id }) {
  const { t, money } = usePrefs()
  const { user } = useAuth()
  const { data, loading, error, reload } = useApi(`/${kind}/${id}`)
  const [slot, setSlot] = useState(null)
  const p = data?.data

  const pick = (s) => {
    if (!user) return navigate('/login')
    if (user.role !== 'athlete') return
    setSlot(s)
  }

  return (
    <Page eyebrow={t(kind === 'trainers' ? 'TRAINER' : 'NUTRITIONIST')} title={p?.name || ''} actions={<Link to={`/discover?type=${kind}`} className="link-btn">← {t('Back to search')}</Link>}>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !p && <Loader />}
      {p && (
        <div className="grid grid-1-2">
          <Card>
            <div className="profile-head">
              <Avatar name={p.name} src={p.photo_url} size={72} />
              <div>
                <h2>{p.name}</h2>
                {p.verified && <Badge tone="green">✓ {t('Verified professional')}</Badge>}
              </div>
            </div>
            <div className="stack">
              <Stars value={p.rating} count={p.reviews_count} />
              {p.specialty && <div><span className="muted">{t('Specialty')}:</span> {p.specialty}</div>}
              {p.location && <div><span className="muted">{t('Location')}:</span> {p.location}</div>}
              <div><span className="muted">{t('Experience')}:</span> {t('{n} years', { n: p.experience_years })}</div>
              <div><span className="muted">{t('Session price')}:</span> <strong>{money(p.session_price)}</strong></div>
              {p.bio && <p>{p.bio}</p>}
              {p.gyms?.length > 0 && (
                <div>
                  <span className="muted">{t('Works at')}:</span>{' '}
                  {p.gyms.map((g) => (
                    <Link key={g.gym_id} to={`/gyms/${g.gym_id}`} className="link-btn">
                      {g.name}
                    </Link>
                  ))}
                </div>
              )}
              {user?.role === 'athlete' && (
                <Button variant="ghost" onClick={() => navigate(`/messages?user=${p.user_id}`)}>
                  ✉ {t('Send a message')}
                </Button>
              )}
            </div>
          </Card>
          <div className="stack-lg">
            <Card title={t('Book a session')} subtitle={t('Pick a time. Online sessions run as a secure video call.')}>
              <SlotList slots={p.slots} onPick={pick} />
            </Card>
            <Card title={t('Reviews')}>
              <Reviews reviews={p.reviews} />
            </Card>
          </div>
        </div>
      )}
      {slot && <BookSlotModal slot={slot} providerName={p?.name} onClose={() => setSlot(null)} onBooked={reload} />}
    </Page>
  )
}

export function GymDetail({ id }) {
  const { t, money, date } = usePrefs()
  const { user } = useAuth()
  const { data, loading, error, reload } = useApi(`/gyms/${id}`)
  const [tier, setTier] = useState('standard')
  const [upgrade, setUpgrade] = useState(false)
  const [slot, setSlot] = useState(null)
  const [option, setOption] = useState(null)
  const g = data?.data
  const mine = g?.my_membership

  const guard = (fn) => () => {
    if (!user) return navigate('/login')
    if (user.role === 'athlete') fn()
  }

  return (
    <Page eyebrow={t('GYM')} title={g?.name || ''} actions={<Link to="/discover?type=gyms" className="link-btn">← {t('Back to search')}</Link>}>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !g && <Loader />}
      {g && (
        <div className="grid grid-1-2">
          <Card>
            <div className="stack">
              <Stars value={g.rating} count={g.reviews_count} />
              <div>📍 {g.location}</div>
              {g.opening_hours && <div>🕒 {g.opening_hours}</div>}
              <div>{t('Capacity')}: {g.capacity} · {t('Equipment')}: {g.equipment_count}</div>
              {g.description && <p>{g.description}</p>}
              {g.owner_user_id && user?.role === 'athlete' && (
                <Button variant="ghost" onClick={() => navigate(`/messages?user=${g.owner_user_id}`)}>
                  ✉ {t('Contact the gym')}
                </Button>
              )}
            </div>
            {g.trainers?.length > 0 && (
              <>
                <h4>{t('Trainers')}</h4>
                <div className="list">
                  {g.trainers.map((tr) => (
                    <Link key={tr.id} to={`/trainers/${tr.id}`} className="row gap">
                      <Avatar name={tr.name} src={tr.photo_url} size={32} />
                      <span>{tr.name}</span>
                      <span className="muted small">{tr.specialty}</span>
                    </Link>
                  ))}
                </div>
              </>
            )}
          </Card>
          <div className="stack-lg">
            <Card title={t('Memberships')} subtitle={t('Your membership becomes a QR code for check-in at the door.')}>
              {mine && (
                <Alert tone="success">
                  <div className="waiting-row">
                    <div>
                      <strong>{t('You are a member')}</strong>
                      <div className="small"><MembershipType membership={mine} /> {t('until {date}', { date: date(mine.end_date) })}</div>
                    </div>
                    {mine.upgrade_price !== null && (
                      <Button size="sm" onClick={() => setUpgrade(true)}>★ {t('Upgrade to VIP')} · {money(mine.upgrade_price)}</Button>
                    )}
                  </div>
                </Alert>
              )}
              {g.vip_monthly_price !== null && (
                <Tabs tabs={[{ key: 'standard', label: t('Standard') }, { key: 'vip', label: '★ VIP' }]} value={tier} onChange={setTier} />
              )}
              <Perks tier={tier} />
              <div className="grid grid-3">
                {g.membership_options.filter((o) => o.tier === tier).map((o) => (
                  <div key={o.membership_type} className="plan-option">
                    <strong>{t(o.membership_type.charAt(0).toUpperCase() + o.membership_type.slice(1))}</strong>
                    <span className="price">{money(o.price)}</span>
                    <span className="muted small">{o.months === 1 ? t('1 month') : t('{n} months', { n: o.months })}</span>
                    <Button size="sm" onClick={guard(() => setOption(o))}>
                      {t('Choose')}
                    </Button>
                  </div>
                ))}
              </div>
            </Card>
            <Card title={t('Book a gym session')} subtitle={t('Visits and classes, subject to gym capacity.')}>
              <SlotList slots={g.slots} onPick={(s) => guard(() => setSlot(s))()} />
            </Card>
            <Card title={t('Reviews')}>
              <Reviews reviews={g.reviews} />
            </Card>
          </div>
        </div>
      )}
      {upgrade && <UpgradeModal membership={mine} onClose={() => setUpgrade(false)} onDone={reload} />}
      {slot && <BookSlotModal slot={slot} providerName={g?.name} onClose={() => setSlot(null)} onBooked={reload} />}
      {option && <MembershipModal gym={g} option={option} onClose={() => setOption(null)} onDone={() => navigate('/memberships')} />}
    </Page>
  )
}
