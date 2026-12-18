import { useEffect } from 'react'
import { AuthProvider, useAuth } from './lib/auth'
import { NotifyProvider } from './lib/notify'
import { PrefsProvider, usePrefs } from './lib/prefs'
import { matchPath, navigate, useLocation } from './lib/router'
import Layout, { Toasts, OfflineBanner } from './components/Layout'
import { Button, Empty, Loader } from './components/ui'
import { ForgotPassword, Login, Register } from './pages/Auth'
import Dashboard from './pages/Dashboard'
import Discover, { GymDetail, ProviderDetail } from './pages/Discover'
import Bookings from './pages/Bookings'
import Workouts, { ExerciseHistory, RoutineEditor, WorkoutDetail } from './pages/Workouts'
import WeeklySummary from './pages/WeeklySummary'
import LiveWorkout from './pages/LiveWorkout'
import Nutrition from './pages/Nutrition'
import Progress from './pages/progress'
import Memberships from './pages/Memberships'
import Supplements from './pages/Supplements'
import Payments from './pages/Payments'
import Reminders from './pages/Reminders'
import Messages from './pages/Messages'
import Notifications from './pages/Notifications'
import Settings from './pages/Settings'
import Verification from './pages/Verification'
import Slots from './pages/Slots'
import Attendance from './pages/Attendance'
import { Programs, TraineeDetail, Trainees } from './pages/Trainer'
import { ClientDetail, Clients, DietPlans } from './pages/Nutritionist'
import { CheckIn, Equipment, Gyms, GymTrainers, Members, Reports } from './pages/GymOwner'
import { DeletionRequests, SupplementRegistry, Users, Verifications } from './pages/Admin'
import Classes from './pages/Classes'
import './App.css'
import './styles.css'

const ALL = ['athlete', 'trainer', 'nutritionist', 'gym_owner', 'admin']
const PROVIDERS = ['trainer', 'nutritionist', 'gym_owner']

/* [pattern, render(params), roles]. Directory pages are also public. */
const ROUTES = [
  ['/dashboard', () => <Dashboard />, ALL],
  ['/discover', () => <Discover />, ALL],
  ['/trainers/:id', (p) => <ProviderDetail kind="trainers" id={p.id} />, ALL],
  ['/nutritionists/:id', (p) => <ProviderDetail kind="nutritionists" id={p.id} />, ALL],
  ['/gyms/:id', (p) => <GymDetail id={p.id} />, ALL],
  ['/classes', () => <Classes />, ALL],
  ['/bookings', () => <Bookings />, ['athlete', ...PROVIDERS]],
  ['/messages', () => <Messages />, ALL],
  ['/notifications', () => <Notifications />, ALL],
  ['/reminders', () => <Reminders />, ALL],
  ['/settings', () => <Settings />, ALL],

  ['/workouts', () => <Workouts />, ['athlete']],
  ['/workouts/live', () => <LiveWorkout />, ['athlete']],
  ['/workouts/:id', (p) => <WorkoutDetail id={p.id} />, ['athlete']],
  ['/routines/new', () => <RoutineEditor />, ['athlete']],
  ['/routines/:id', (p) => <RoutineEditor id={p.id} />, ['athlete']],
  ['/exercises/:id', (p) => <ExerciseHistory id={p.id} />, ['athlete']],
  ['/summary', () => <WeeklySummary />, ['athlete']],
  ['/nutrition', () => <Nutrition />, ['athlete']],
  ['/progress', () => <Progress />, ['athlete']],
  ['/memberships', () => <Memberships />, ['athlete']],
  ['/supplements', () => <Supplements />, ['athlete']],
  ['/payments', () => <Payments />, ['athlete']],

  ['/slots', () => <Slots />, PROVIDERS],
  ['/attendance', () => <Attendance />, PROVIDERS],
  ['/verification', () => <Verification />, ['trainer', 'nutritionist']],
  ['/trainees', () => <Trainees />, ['trainer']],
  ['/trainees/:id', (p) => <TraineeDetail id={p.id} />, ['trainer']],
  ['/trainees/:athlete/workouts/:id', (p) => <WorkoutDetail athleteId={p.athlete} id={p.id} />, ['trainer']],
  ['/trainees/:athlete/exercises/:id', (p) => <ExerciseHistory athleteId={p.athlete} id={p.id} />, ['trainer']],
  ['/programs', () => <Programs />, ['trainer']],
  ['/clients', () => <Clients />, ['nutritionist']],
  ['/clients/:id', (p) => <ClientDetail id={p.id} />, ['nutritionist']],
  ['/diet-plans', () => <DietPlans />, ['nutritionist']],

  ['/gyms', () => <Gyms />, ['gym_owner']],
  ['/gym/members', () => <Members />, ['gym_owner']],
  ['/gym/trainers', () => <GymTrainers />, ['gym_owner']],
  ['/gym/equipment', () => <Equipment />, ['gym_owner']],
  ['/gym/check-in', () => <CheckIn />, ['gym_owner']],
  ['/gym/reports', () => <Reports />, ['gym_owner']],

  ['/admin/verifications', () => <Verifications />, ['admin']],
  ['/admin/users', () => <Users />, ['admin']],
  ['/admin/supplements', () => <SupplementRegistry />, ['admin']],
  ['/admin/deletion-requests', () => <DeletionRequests />, ['admin']],
]

/* Old links from the first version of the app. */
const ALIASES = { '/': '/dashboard', '/admin': '/dashboard' }

function resolve(path) {
  for (const [pattern, render, roles] of ROUTES) {
    const params = matchPath(pattern, path)
    if (params) return { render: () => render(params), roles }
  }
  return null
}

function Router() {
  const { path } = useLocation()
  const { user, ready } = useAuth()
  const { t } = usePrefs()
  const isAuthPage = path === '/login' || path === '/register' || path === '/forgot-password'

  useEffect(() => {
    if (!ready) return
    if (ALIASES[path]) navigate(user ? ALIASES[path] : '/login', { replace: true })
    else if (!user && !isAuthPage) navigate('/login', { replace: true })
    else if (user && isAuthPage) navigate('/dashboard', { replace: true })
  }, [path, user, ready, isAuthPage])

  useEffect(() => {
    window.scrollTo(0, 0)
  }, [path])

  if (!ready) return <Loader />

  if (!user) {
    return (
      <>
        <OfflineBanner />
        {path === '/register' ? <Register /> : path === '/forgot-password' ? <ForgotPassword /> : <Login />}
      </>
    )
  }

  const route = resolve(path)
  let content
  if (!route) {
    content = <Empty icon="?" title={t('Page not found')} action={<Button onClick={() => navigate('/dashboard')}>{t('Go to dashboard')}</Button>} />
  } else if (!route.roles.includes(user.role)) {
    content = <Empty icon="⛔" title={t('This page is not available for your account.')} action={<Button onClick={() => navigate('/dashboard')}>{t('Go to dashboard')}</Button>} />
  } else {
    content = route.render()
  }

  return (
    <Layout path={path} key={user.id}>
      {content}
    </Layout>
  )
}

export default function App() {
  return (
    <PrefsProvider>
      <AuthProvider>
        <NotifyProvider>
          <Router />
          <Toasts />
        </NotifyProvider>
      </AuthProvider>
    </PrefsProvider>
  )
}
