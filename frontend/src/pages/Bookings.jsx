import { useState } from 'react'
import { useAuth } from '../lib/auth'
import { useApi, useInterval } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import BookingCard from '../components/BookingCard'
import WaitingCard from '../components/WaitingCard'
import { Button, Card, Empty, ErrorBox, Loader, Page, Tabs } from '../components/ui'

export default function Bookings() {
  const { user } = useAuth()
  const { t } = usePrefs()
  const isAthlete = user?.role === 'athlete'
  const [tab, setTab] = useState(isAthlete ? 'upcoming' : 'pending')

  const params = tab === 'pending' ? { status: 'pending', scope: 'upcoming' } : { scope: tab }
  const { data, loading, error, reload } = useApi('/bookings', params)
  useInterval(reload, 60000)

  const bookings = data?.data || []

  const tabs = [
    ...(isAthlete ? [] : [{ key: 'pending', label: t('Requests') }]),
    { key: 'upcoming', label: t('Upcoming') },
    { key: 'past', label: t('Past') },
    { key: 'all', label: t('All') },
  ]

  return (
    <Page
      eyebrow={t(isAthlete ? 'YOUR SCHEDULE' : 'SESSION MANAGEMENT')}
      title={t(isAthlete ? 'My Bookings' : 'Bookings')}
      subtitle={t(
        isAthlete
          ? 'Join online sessions, pay, cancel and rate your sessions.'
          : 'Accept pay-on-arrival requests, run sessions and record payments.'
      )}
      actions={
        isAthlete ? (
          <Link to="/discover">
            <Button>{t('New booking')}</Button>
          </Link>
        ) : (
          <Link to="/slots">
            <Button variant="ghost">{t('Manage availability')}</Button>
          </Link>
        )
      }
    >
      <Tabs tabs={tabs} value={tab} onChange={setTab} />
      <ErrorBox message={error} onRetry={reload} />
      {isAthlete && tab === 'upcoming' && <WaitingCard onBooked={reload} />}
      <Card>
        {loading && !data ? (
          <Loader />
        ) : bookings.length ? (
          <div className="list">
            {bookings.map((b) => (
              <BookingCard key={b.booking_id} booking={b} onChange={reload} />
            ))}
          </div>
        ) : (
          <Empty icon="◷" title={t('Nothing here yet')} text={t(isAthlete ? 'Find a trainer, nutritionist or gym to book your first session.' : 'New bookings will appear here.')} />
        )}
      </Card>
    </Page>
  )
}
