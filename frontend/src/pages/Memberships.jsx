import { useState } from 'react'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import CheckInQr from '../components/CheckInQr'
import { UpgradeModal } from '../components/Checkout'
import { MembershipType, VipBadge } from '../components/Vip'
import { Alert, Button, Card, Empty, ErrorBox, Loader, Page, StatusBadge } from '../components/ui'

export default function Memberships() {
  const { t, date, dateTime, money } = usePrefs()
  const memberships = useApi('/memberships')
  const attendance = useApi('/attendance')
  const list = memberships.data?.data || []
  const valid = list.filter((m) => m.is_valid_today)
  const [upgrade, setUpgrade] = useState(null)

  return (
    <Page
      eyebrow={t('GYM ACCESS')}
      title={t('Gym Pass')}
      subtitle={t('Your memberships and the QR code that opens the gym door.')}
      actions={<Link to="/discover?type=gyms"><Button variant="ghost">{t('Find a gym')}</Button></Link>}
    >
      <div className="grid grid-1-2">
        <Card title={t('Check-in code')}>
          {valid.length === 0 && memberships.data && (
            <Alert tone="warning">{t('You have no active membership today. Entry will be refused unless you booked a gym session.')}</Alert>
          )}
          {valid.some((m) => m.tier === 'vip') && <p className="center m0"><VipBadge /></p>}
          <CheckInQr hint="Refreshes in {s}s · show it at the gym entrance" />
        </Card>

        <div className="stack-lg">
          <Card title={t('Memberships')}>
            <ErrorBox message={memberships.error} onRetry={memberships.reload} />
            {memberships.loading && !memberships.data ? (
              <Loader />
            ) : list.length === 0 ? (
              <Empty icon="⌖" title={t('No memberships yet')} action={<Link to="/discover?type=gyms"><Button>{t('Browse gyms')}</Button></Link>} />
            ) : (
              <div className="list">
                {list.map((m) => (
                  <div key={m.membership_id} className="membership-row">
                    <div className="row between wrap gap-sm">
                      <Link to={`/gyms/${m.gym_id}`}><strong>{m.gym_name}</strong></Link>
                      <StatusBadge status={m.status} />
                    </div>
                    <MembershipType membership={m} />
                    <span className="muted small">{date(m.start_date)} → {date(m.end_date)} · {money(m.price)}</span>
                    {m.status === 'pending' && <span className="muted small">{t('Pay at the desk to activate')}</span>}
                    {m.upgrade_price !== null && (
                      <div><Button size="sm" variant="ghost" onClick={() => setUpgrade(m)}>★ {t('Upgrade to VIP')} · {money(m.upgrade_price)}</Button></div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </Card>

          <Card title={t('Check-in history')}>
            {(attendance.data?.data || []).length === 0 ? (
              <p className="muted">{t('No visits yet.')}</p>
            ) : (
              <div className="list">
                {attendance.data.data.map((a) => (
                  <div key={a.attendance_id} className="row between">
                    <span>{a.gym}</span>
                    <span className="muted small">{dateTime(a.check_in_time)}</span>
                  </div>
                ))}
              </div>
            )}
          </Card>
        </div>
      </div>
      {upgrade && <UpgradeModal membership={upgrade} onClose={() => setUpgrade(null)} onDone={memberships.reload} />}
    </Page>
  )
}
