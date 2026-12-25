import { useEffect, useRef, useState } from 'react'
import { useAuth } from '../lib/auth'
import { useNotify } from '../lib/notify'
import { useInstall } from '../lib/install'
import { usePrefs } from '../lib/prefs'
import { useOnline } from '../lib/hooks'
import { Link, navigate } from '../lib/router'
import { Avatar } from './ui'
import RestAlert from './RestAlert'
import ErrorBoundary from './ErrorBoundary'
import { useLiveWorkout } from '../lib/workout'
import { LiveBanner } from '../pages/Workouts'

export const NAV = {
  athlete: [
    { section: 'MAIN MENU' },
    { to: '/dashboard', icon: '▦', label: 'Dashboard' },
    { to: '/discover', icon: '⌕', label: 'Discover' },
    { to: '/classes', icon: '▤', label: 'Classes' },
    { to: '/bookings', icon: '◷', label: 'My Bookings' },
    { to: '/workouts', icon: '🏋', label: 'Workouts' },
    { to: '/nutrition', icon: '◉', label: 'Nutrition' },
    { to: '/progress', icon: '▥', label: 'Progress' },
    { section: 'TOOLS' },
    { to: '/memberships', icon: '⌖', label: 'Gym Pass' },
    { to: '/supplements', icon: '⌗', label: 'Supplement Check' },
    { to: '/reminders', icon: '⏰', label: 'Reminders' },
    { to: '/messages', icon: '✉', label: 'Messages' },
    { to: '/payments', icon: '₪', label: 'Payments' },
  ],
  trainer: [
    { section: 'MAIN MENU' },
    { to: '/dashboard', icon: '▦', label: 'Dashboard' },
    { to: '/bookings', icon: '◷', label: 'Sessions' },
    { to: '/slots', icon: '▤', label: 'Availability' },
    { to: '/classes', icon: '☰', label: 'Class timetable' },
    { to: '/attendance', icon: '☑', label: 'Attendance' },
    { to: '/trainees', icon: '♙', label: 'Trainees' },
    { to: '/programs', icon: '🏋', label: 'Program Builder' },
    { section: 'ACCOUNT' },
    { to: '/verification', icon: '✓', label: 'Verification' },
    { to: '/messages', icon: '✉', label: 'Messages' },
    { to: '/reminders', icon: '⏰', label: 'Reminders' },
  ],
  nutritionist: [
    { section: 'MAIN MENU' },
    { to: '/dashboard', icon: '▦', label: 'Dashboard' },
    { to: '/bookings', icon: '◷', label: 'Consultations' },
    { to: '/slots', icon: '▤', label: 'Availability' },
    { to: '/attendance', icon: '☑', label: 'Attendance' },
    { to: '/clients', icon: '♙', label: 'Clients' },
    { to: '/diet-plans', icon: '◉', label: 'Diet Plans' },
    { section: 'ACCOUNT' },
    { to: '/verification', icon: '✓', label: 'Verification' },
    { to: '/messages', icon: '✉', label: 'Messages' },
    { to: '/reminders', icon: '⏰', label: 'Reminders' },
  ],
  gym_owner: [
    { section: 'MAIN MENU' },
    { to: '/dashboard', icon: '▦', label: 'Dashboard' },
    { to: '/gyms', icon: '⌂', label: 'My Gyms' },
    { to: '/gym/check-in', icon: '⌗', label: 'Check-in Scanner' },
    { to: '/gym/members', icon: '♙', label: 'Members' },
    { to: '/gym/trainers', icon: '🏋', label: 'Trainers' },
    { to: '/gym/equipment', icon: '⚙', label: 'Equipment' },
    { to: '/gym/reports', icon: '▥', label: 'Reports' },
    { section: 'SESSIONS' },
    { to: '/bookings', icon: '◷', label: 'Booking Requests' },
    { to: '/slots', icon: '▤', label: 'Session Slots' },
    { to: '/attendance', icon: '☑', label: 'Attendance' },
    { to: '/messages', icon: '✉', label: 'Messages' },
  ],
  admin: [
    { section: 'ADMINISTRATION' },
    { to: '/dashboard', icon: '▦', label: 'Overview' },
    { to: '/admin/verifications', icon: '✓', label: 'Verifications' },
    { to: '/admin/users', icon: '♙', label: 'Users' },
    { to: '/admin/supplements', icon: '⌗', label: 'Supplements' },
    { to: '/admin/deletion-requests', icon: '⌫', label: 'Deletion Requests' },
    { to: '/messages', icon: '✉', label: 'Messages' },
  ],
}

export function Logo({ compact }) {
  return (
    <div className="logo">
      <h2>
        FIT<span>SYNC</span>
      </h2>
      {!compact && <p>YOUR FITNESS. YOUR WAY.</p>}
    </div>
  )
}

function Sidebar({ path, open, onClose }) {
  const { user } = useAuth()
  const { t } = usePrefs()
  const items = NAV[user?.role] || []
  const { state: installState, install } = useInstall()

  const isActive = (to) => path === to || (to !== '/dashboard' && path.startsWith(`${to}/`))

  return (
    <>
      <div className={`sidebar-scrim ${open ? 'show' : ''}`} onClick={onClose} />
      <aside className={`sidebar ${open ? 'open' : ''}`}>
        <Link to="/dashboard" onClick={onClose}>
          <Logo />
        </Link>
        <nav className="sidebar-nav">
          {items.map((item) =>
            item.section ? (
              <p key={item.section} className="nav-label">
                {t(item.section)}
              </p>
            ) : (
              <Link key={item.to} to={item.to} className={`nav-item ${isActive(item.to) ? 'active' : ''}`} onClick={onClose}>
                <span className="nav-icon">{item.icon}</span> {t(item.label)}
              </Link>
            )
          )}
          <p className="nav-label">{t('SETTINGS')}</p>
          <Link to="/settings" className={`nav-item ${path === '/settings' ? 'active' : ''}`} onClick={onClose}>
            <span className="nav-icon">⚙</span> {t('Settings')}
          </Link>
          {installState === 'ready' && (
            <button type="button" className="nav-item nav-install" onClick={install}>
              <span className="nav-icon">↓</span> {t('Install the app')}
            </button>
          )}
        </nav>
      </aside>
    </>
  )
}

function NotificationBell() {
  const { items, unread, markRead, markAllRead } = useNotify()
  const { t, dateTime } = usePrefs()
  const [open, setOpen] = useState(false)
  const ref = useRef(null)

  useEffect(() => {
    if (!open) return undefined
    const onClick = (e) => !ref.current?.contains(e.target) && setOpen(false)
    document.addEventListener('mousedown', onClick)
    return () => document.removeEventListener('mousedown', onClick)
  }, [open])

  const openItem = async (n) => {
    if (!n.is_read) await markRead(n.notification_id).catch(() => {})
    setOpen(false)
    if (n.link) navigate(n.link)
  }

  return (
    <div className="bell" ref={ref}>
      <button type="button" className="icon-btn" onClick={() => setOpen((v) => !v)} aria-label={t('Notifications')}>
        🔔
        {unread > 0 && <span className="bell-count">{unread > 99 ? '99+' : unread}</span>}
      </button>
      {open && (
        <div className="dropdown bell-menu">
          <div className="dropdown-head">
            <strong>{t('Notifications')}</strong>
            <div className="row gap-sm">
              {unread > 0 && (
                <button type="button" className="link-btn" onClick={markAllRead}>
                  {t('Mark all read')}
                </button>
              )}
              <Link to="/notifications" className="link-btn" onClick={() => setOpen(false)}>
                {t('See all')}
              </Link>
            </div>
          </div>
          {items.length === 0 && <p className="muted small pad">{t('No notifications yet.')}</p>}
          {items.slice(0, 8).map((n) => (
            <button type="button" key={n.notification_id} className={`bell-item ${n.is_read ? '' : 'unread'}`} onClick={() => openItem(n)}>
              <strong>{n.title}</strong>
              <span>{n.message}</span>
              <small>{dateTime(n.created_at)}</small>
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

function Topbar({ onMenu }) {
  const { user, signOut } = useAuth()
  const { t, lang, setLang, theme, toggleTheme } = usePrefs()

  return (
    <header className="topbar">
      <button type="button" className="icon-btn menu-btn" onClick={onMenu} aria-label={t('Menu')}>
        ☰
      </button>
      <div className="topbar-spacer" />
      <button type="button" className="chip-btn" onClick={() => setLang(lang === 'ar' ? 'en' : 'ar')} title={t('Language')}>
        {lang === 'ar' ? 'English' : 'العربية'}
      </button>
      <button type="button" className="icon-btn" onClick={toggleTheme} title={t(theme === 'dark' ? 'Light mode' : 'Dark mode')}>
        {theme === 'dark' ? '☀' : '☾'}
      </button>
      <NotificationBell />
      <div className="topbar-user">
        <Avatar name={user?.name} src={user?.photo_url} size={34} />
        <div className="topbar-user-text">
          <strong>{user?.name}</strong>
          <span>{t(ROLE_LABELS[user?.role] || '')}</span>
        </div>
      </div>
      <button type="button" className="chip-btn" onClick={signOut}>
        {t('Sign out')}
      </button>
    </header>
  )
}

export const ROLE_LABELS = {
  athlete: 'Athlete',
  trainer: 'Trainer',
  nutritionist: 'Nutritionist',
  gym_owner: 'Gym Owner',
  admin: 'Administrator',
}

export function Toasts() {
  const { toasts, dismiss } = useNotify()
  return (
    <div className="toasts" aria-live="polite">
      {toasts.map((toast) => (
        <div key={toast.id} className={`toast toast-${toast.type}`} onClick={() => dismiss(toast.id)}>
          {toast.message}
        </div>
      ))}
    </div>
  )
}

export function OfflineBanner() {
  const online = useOnline()
  const { t } = usePrefs()
  if (online) return null
  return <div className="offline-banner">{t('You are offline. Showing the last saved data; changes need a connection.')}</div>
}

/** Floating shortcut back to a workout in progress, on every other page. */
function LiveWorkoutStrip({ path }) {
  const workout = useLiveWorkout()
  if (!workout || path === '/workouts/live' || path === '/workouts') return null
  return (
    <div className="live-strip">
      <LiveBanner workout={workout} compact />
    </div>
  )
}

export default function Layout({ path, children }) {
  const [menuOpen, setMenuOpen] = useState(false)
  const { user } = useAuth()
  const { t } = usePrefs()

  return (
    <div className="app-layout">
      <Sidebar path={path} open={menuOpen} onClose={() => setMenuOpen(false)} />
      <div className="app-main">
        <Topbar onMenu={() => setMenuOpen(true)} />
        <OfflineBanner />
        {user?.password_expired && path !== '/settings' && (
          <div className="alert alert-warning inset">
            {t('Your password has expired. Please change it in Settings.')}{' '}
            <Link to="/settings" className="link-btn">
              {t('Change password')}
            </Link>
          </div>
        )}
        <main className="main-content">
          {/* key: a new page starts with a fresh boundary */}
          <ErrorBoundary key={path}>{children}</ErrorBoundary>
          <LiveWorkoutStrip path={path} />
          <RestAlert path={path} />
        </main>
      </div>
    </div>
  )
}
