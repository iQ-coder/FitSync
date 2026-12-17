import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import BookingCard from '../components/BookingCard'
import DataAccess from '../components/DataAccess'
import WeeklyGoal from '../components/WeeklyGoal'
import { Alert, Button, Card, Empty, ErrorBox, Grid, Loader, Page, Progress, Stat, StatusBadge } from '../components/ui'

function Upcoming({ bookings, reload }) {
  const { t } = usePrefs()
  return (
    <Card title={t('Upcoming sessions')} action={<Link to="/bookings" className="link-btn">{t('View all')}</Link>}>
      {bookings?.length ? (
        <div className="list">
          {bookings.map((b) => (
            <BookingCard key={b.booking_id} booking={b} onChange={reload} />
          ))}
        </div>
      ) : (
        <Empty icon="◷" title={t('No upcoming sessions')} />
      )}
    </Card>
  )
}

function AthleteHome({ d, reload }) {
  const { t, number } = usePrefs()
  const tr = d.training
  const n = d.nutrition
  const p = d.progress
  const diff = p.latest_weight !== null && p.previous_weight !== null ? p.latest_weight - p.previous_weight : null

  return (
    <>
      {!d.profile_complete && (
        <Alert tone="info">
          {t('Complete your profile (goal, date of birth, health notes) so your trainer and nutritionist can personalise your plans.')}{' '}
          <Link to="/settings" className="link-btn">{t('Complete profile')}</Link>
        </Alert>
      )}
      <DataAccess kind="trainers" requestsOnly />
      <DataAccess kind="nutritionists" requestsOnly />
      <Grid cols={4}>
        <Stat
          label={t("Today's workout")}
          icon="🏋"
          value={tr.exercises_today ? `${tr.completed_today}/${tr.exercises_today}` : t('Rest')}
          hint={tr.plan ? tr.plan.title : t('No active plan')}
        />
        <Stat
          label={t('Calories today')}
          icon="◉"
          value={number(n.calories_today)}
          hint={n.target_calories ? t('of {target} kcal target', { target: number(n.target_calories) }) : t('No diet plan yet')}
        />
        <Stat
          label={t('Current weight')}
          icon="▥"
          value={p.latest_weight !== null ? `${number(p.latest_weight, 1)} kg` : '—'}
          tone={diff === null ? null : diff <= 0 ? 'green' : 'red'}
          hint={diff !== null ? `${diff > 0 ? '+' : ''}${number(diff, 1)} kg` : t('Log your weight in Progress')}
        />
        <Stat label={t('7-day adherence')} icon="✓" value={tr.adherence_7d !== null ? `${tr.adherence_7d}%` : '—'} hint={t('Completed planned exercises')} />
      </Grid>

      {n.target_calories && (
        <Card title={t('Daily calories')} subtitle={n.plan_title}>
          <Progress value={n.calories_today} max={n.target_calories} />
        </Card>
      )}

      <div className="grid grid-2-1">
        <div className="stack-lg">
          <WeeklyGoal week={tr.weekly} onSaved={reload} />
          <Upcoming bookings={d.upcoming_bookings} reload={reload} />
        </div>
        <Card title={t('Quick actions')}>
          <div className="quick-actions">
            <Link to="/discover" className="quick">⌕ {t('Find a trainer')}</Link>
            <Link to="/workouts" className="quick">🏋 {t("Today's workout")}</Link>
            <Link to="/nutrition" className="quick">◉ {t('Log a meal')}</Link>
            <Link to="/summary" className="quick">▥ {t('Weekly summary')}</Link>
            <Link to="/memberships" className="quick">⌖ {t('Gym check-in QR')}</Link>
            <Link to="/supplements" className="quick">⌗ {t('Scan a supplement')}</Link>
          </div>
        </Card>
      </div>
    </>
  )
}

function ProviderHome({ d, reload, role }) {
  const { t, money, number } = usePrefs()
  return (
    <>
      {d.certification_status !== 'approved' && (
        <Alert tone="warning">
          {t('Your account is not verified yet ({status}). Upload your certificate to appear in search and accept bookings.', {
            status: t(d.certification_status.replace('_', ' ')),
          })}{' '}
          <Link to="/verification" className="link-btn">{t('Go to verification')}</Link>
        </Alert>
      )}
      <AttendanceAlert count={d.attendance_to_mark} />
      <Grid cols={4}>
        <Stat label={t(role === 'trainer' ? 'Active trainees' : 'Active clients')} icon="♙" value={d.clients_count} />
        <Stat label={t('Pending requests')} icon="◷" value={d.pending_requests} tone={d.pending_requests ? 'yellow' : null} />
        <Stat label={t('Sessions this month')} icon="▦" value={d.sessions_this_month} hint={t('Earnings: {amount}', { amount: money(d.earnings_this_month) })} />
        <Stat
          label={t('Rating')}
          icon="★"
          value={d.rating ? number(d.rating, 1) : '—'}
          hint={t('{count} reviews · {plans} active plans', { count: d.reviews_count, plans: d.active_plans })}
        />
      </Grid>
      <div className="grid grid-2-1">
        <Upcoming bookings={d.upcoming_bookings} reload={reload} />
        <Card title={t('Quick actions')}>
          <div className="quick-actions">
            <Link to="/slots" className="quick">▤ {t('Publish availability')}</Link>
            {role === 'trainer' ? (
              <>
                <Link to="/programs" className="quick">🏋 {t('Build a program')}</Link>
                <Link to="/trainees" className="quick">♙ {t('Trainee progress')}</Link>
              </>
            ) : (
              <>
                <Link to="/diet-plans" className="quick">◉ {t('Create a diet plan')}</Link>
                <Link to="/clients" className="quick">♙ {t('Client health data')}</Link>
              </>
            )}
            <Link to="/messages" className="quick">✉ {t('Messages')}</Link>
          </div>
        </Card>
      </div>
    </>
  )
}

function AttendanceAlert({ count }) {
  const { t } = usePrefs()
  if (!count) return null
  return (
    <Alert tone="info">
      {t('Who came? Attendance to mark: {n}', { n: count })}{' '}
      <Link to="/attendance" className="link-btn">{t('Mark attendance')}</Link>
    </Alert>
  )
}

function OwnerHome({ d, reload }) {
  const { t, money } = usePrefs()
  return (
    <>
      {d.gyms_count === 0 && (
        <Alert tone="info">
          {t('Add your first gym to start selling memberships.')} <Link to="/gyms" className="link-btn">{t('Add gym')}</Link>
        </Alert>
      )}
      <AttendanceAlert count={d.attendance_to_mark} />
      <Grid cols={4}>
        <Stat label={t('Active members')} icon="♙" value={d.active_members} hint={t('{count} gyms', { count: d.gyms_count })} />
        <Stat label={t('Check-ins today')} icon="⌗" value={d.check_ins_today} />
        <Stat label={t('Revenue this month')} icon="₪" value={money(d.revenue_this_month)} />
        <Stat
          label={t('Needs attention')}
          icon="⚠"
          value={d.pending_requests + d.pending_membership_payments + d.equipment_attention}
          tone={d.pending_requests + d.pending_membership_payments + d.equipment_attention ? 'yellow' : null}
          hint={t('{a} requests · {b} unpaid · {c} equipment', { a: d.pending_requests, b: d.pending_membership_payments, c: d.equipment_attention })}
        />
      </Grid>
      <div className="grid grid-2-1">
        <Upcoming bookings={d.upcoming_bookings} reload={reload} />
        <Card title={t('Quick actions')}>
          <div className="quick-actions">
            <Link to="/gym/check-in" className="quick">⌗ {t('Open check-in scanner')}</Link>
            <Link to="/gym/members" className="quick">♙ {t('Register a member')}</Link>
            <Link to="/gym/equipment" className="quick">⚙ {t('Schedule maintenance')}</Link>
            <Link to="/gym/reports" className="quick">▥ {t('Monthly report')}</Link>
          </div>
        </Card>
      </div>
    </>
  )
}

function AdminHome({ d }) {
  const { t, money } = usePrefs()
  const roles = d.users_by_role || {}
  return (
    <>
      <Grid cols={4}>
        <Stat label={t('Pending verifications')} icon="✓" value={d.pending_verifications} tone={d.pending_verifications ? 'yellow' : null} />
        <Stat label={t('Deletion requests')} icon="⌫" value={d.pending_deletions} tone={d.pending_deletions ? 'yellow' : null} />
        <Stat label={t('Bookings this month')} icon="◷" value={d.bookings_this_month} hint={money(d.revenue_this_month)} />
        <Stat
          label={t('Supplement scans')}
          icon="⌗"
          value={d.scans_this_month}
          hint={t('{count} suspicious', { count: d.suspicious_scans_this_month })}
          tone={d.suspicious_scans_this_month ? 'red' : null}
        />
      </Grid>
      <div className="grid grid-2">
        <Card title={t('Users by role')}>
          <table className="table">
            <tbody>
              {Object.entries(roles).map(([role, total]) => (
                <tr key={role}>
                  <td>{t(role === 'gym_owner' ? 'Gym Owner' : role.charAt(0).toUpperCase() + role.slice(1))}</td>
                  <td className="end">
                    <strong>{total}</strong>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
        <Card title={t('Quick actions')}>
          <div className="quick-actions">
            <Link to="/admin/verifications" className="quick">✓ {t('Review certificates')}</Link>
            <Link to="/admin/supplements" className="quick">⌗ {t('Register supplements')}</Link>
            <Link to="/admin/users" className="quick">♙ {t('Manage users')}</Link>
          </div>
          <p className="muted small">
            {t('Active gyms')}: <strong>{d.active_gyms}</strong>
          </p>
        </Card>
      </div>
    </>
  )
}

export default function Dashboard() {
  const { user } = useAuth()
  const { t } = usePrefs()
  const { data, loading, error, reload } = useApi('/dashboard')
  const first = (user?.name || '').split(' ')[0]

  return (
    <Page
      eyebrow={t('WELCOME BACK')}
      title={t('Hello, {name}', { name: first })}
      subtitle={t("Here's what is happening today.")}
      actions={
        user?.role === 'athlete' ? (
          <Link to="/discover">
            <Button>{t('Book a session')}</Button>
          </Link>
        ) : user?.profile?.certification_status ? (
          <StatusBadge status={user.profile.certification_status} />
        ) : null
      }
    >
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data && <Loader />}
      {data && (
        <div className="stack-lg">
          {data.role === 'athlete' && <AthleteHome d={data} reload={reload} />}
          {(data.role === 'trainer' || data.role === 'nutritionist') && <ProviderHome d={data} reload={reload} role={data.role} />}
          {data.role === 'gym_owner' && <OwnerHome d={data} reload={reload} />}
          {data.role === 'admin' && <AdminHome d={data} />}
        </div>
      )}
    </Page>
  )
}
