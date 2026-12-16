import { useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useAuth } from '../lib/auth'
import { usePrefs } from '../lib/prefs'
import { Link, navigate } from '../lib/router'
import { Logo } from '../components/Layout'
import { Button, Field, Input, ErrorBox, Alert } from '../components/ui'

function AuthShell({ title, subtitle, children }) {
  const { t, lang, setLang, theme, toggleTheme } = usePrefs()

  return (
    <div className="auth">
      <div className="auth-hero">
        <Logo />
        <h1>{t('Train smarter. Eat better. Track everything.')}</h1>
        <p>{t('Trainers, nutritionists and gyms in one secure platform.')}</p>
        <ul className="auth-points">
          <li>✓ {t('Book verified trainers and nutritionists')}</li>
          <li>✓ {t('Personal training and diet plans')}</li>
          <li>✓ {t('QR gym check-in and supplement verification')}</li>
        </ul>
      </div>
      <div className="auth-panel">
        <div className="auth-tools">
          <button type="button" className="chip-btn" onClick={() => setLang(lang === 'ar' ? 'en' : 'ar')}>
            {lang === 'ar' ? 'English' : 'العربية'}
          </button>
          <button type="button" className="icon-btn" onClick={toggleTheme}>
            {theme === 'dark' ? '☀' : '☾'}
          </button>
        </div>
        <div className="auth-card">
          <h2>{title}</h2>
          {subtitle && <p className="muted">{subtitle}</p>}
          {import.meta.env.VITE_DEMO === 'true' && (
            <Alert tone="warning">{t('This is a demo site. Data is erased every day, so do not enter real personal information or a password you use elsewhere.')}</Alert>
          )}
          {children}
        </div>
      </div>
    </div>
  )
}

function OtpStep({ challenge, onBack }) {
  const { t } = usePrefs()
  const { signIn } = useAuth()
  const [code, setCode] = useState(challenge.dev_code || '')
  const [error, setError] = useState(null)
  const [info, setInfo] = useState(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const res = await api.post('/otp/verify', { email: challenge.email, purpose: challenge.purpose, code: code.trim() })
      signIn(res.data)
      navigate('/dashboard', { replace: true })
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  const resend = async () => {
    setError(null)
    try {
      const res = await api.post('/otp/resend', { email: challenge.email, purpose: challenge.purpose })
      if (res.data.dev_code) setCode(res.data.dev_code)
      setInfo(t('A new code was sent.'))
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  return (
    <form onSubmit={submit} className="stack">
      <Alert tone="info">
        {t(challenge.purpose === 'login' ? 'Two-step verification: enter the 6-digit code sent to {email}.' : 'Verify your email: enter the 6-digit code sent to {email}.', {
          email: challenge.email,
        })}
      </Alert>
      {challenge.dev_code && <p className="muted small">{t('Development mode: the code was filled in for you.')}</p>}
      <Field label={t('Verification code')}>
        <Input
          value={code}
          onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 8))}
          inputMode="numeric"
          autoComplete="one-time-code"
          className="input otp-input"
          autoFocus
          required
        />
      </Field>
      <ErrorBox message={error} />
      {info && <p className="muted small">{info}</p>}
      <Button type="submit" busy={busy} className="btn-block">
        {t('Verify and continue')}
      </Button>
      <div className="row between">
        <button type="button" className="link-btn" onClick={onBack}>
          ← {t('Go back')}
        </button>
        <button type="button" className="link-btn" onClick={resend}>
          {t('Resend code')}
        </button>
      </div>
    </form>
  )
}

export function Login() {
  const { t } = usePrefs()
  const { signIn } = useAuth()
  const [form, setForm] = useState({ login: '', password: '' })
  const [challenge, setChallenge] = useState(null)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const res = await api.post('/login', form)
      if (res.data.otp_required) setChallenge(res.data)
      else {
        signIn(res.data)
        navigate('/dashboard', { replace: true })
      }
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AuthShell title={t(challenge ? 'Enter your code' : 'Welcome back')} subtitle={challenge ? null : t('Sign in with your email or phone number.')}>
      {challenge ? (
        <OtpStep challenge={challenge} onBack={() => setChallenge(null)} />
      ) : (
        <form onSubmit={submit} className="stack">
          <Field label={t('Email or phone')}>
            <Input value={form.login} onChange={(e) => setForm({ ...form, login: e.target.value })} autoComplete="username" required autoFocus />
          </Field>
          <Field label={t('Password')}>
            <Input
              type="password"
              value={form.password}
              onChange={(e) => setForm({ ...form, password: e.target.value })}
              autoComplete="current-password"
              required
            />
          </Field>
          <ErrorBox message={error} />
          <Button type="submit" busy={busy} className="btn-block">
            {t('Sign in')}
          </Button>
          <p className="muted center">
            {t("Don't have an account?")} <Link to="/register">{t('Create one')}</Link>
          </p>
          <details className="demo-box">
            <summary>{t('Demo accounts')}</summary>
            <p className="small muted">{t('Password for all demo accounts')}: <code>DemoPassword!123</code></p>
            <div className="demo-list">
              {['athlete@example.test', 'trainer@example.test', 'nutritionist@example.test', 'owner@example.test', 'admin@fitsync.test'].map((email) => (
                <button type="button" key={email} className="chip-btn" onClick={() => setForm({ login: email, password: 'DemoPassword!123' })}>
                  {email}
                </button>
              ))}
            </div>
          </details>
        </form>
      )}
    </AuthShell>
  )
}

const ROLES = [
  { value: 'athlete', label: 'Athlete', hint: 'Book sessions, follow plans and track progress.' },
  { value: 'trainer', label: 'Trainer', hint: 'Offer sessions and build training programs.' },
  { value: 'nutritionist', label: 'Nutritionist', hint: 'Consult clients and design diet plans.' },
  { value: 'gym_owner', label: 'Gym Owner', hint: 'Manage memberships, staff and equipment.' },
]

export function Register() {
  const { t, lang } = usePrefs()
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', password_confirmation: '', role: 'athlete' })
  const [challenge, setChallenge] = useState(null)
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const set = (key) => (e) => setForm({ ...form, [key]: e.target.value })

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    setErrors({})
    try {
      const res = await api.post('/register', { ...form, phone: form.phone || null, locale: lang })
      setChallenge(res.data)
    } catch (err) {
      setErrors(fieldErrors(err))
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  if (challenge) {
    return (
      <AuthShell title={t('Verify your email')}>
        <OtpStep challenge={challenge} onBack={() => setChallenge(null)} />
      </AuthShell>
    )
  }

  return (
    <AuthShell title={t('Create your account')} subtitle={t('Join FitSync in less than a minute.')}>
      <form onSubmit={submit} className="stack">
        <div className="role-picker">
          {ROLES.map((r) => (
            <button
              type="button"
              key={r.value}
              className={`role-option ${form.role === r.value ? 'active' : ''}`}
              onClick={() => setForm({ ...form, role: r.value })}
            >
              <strong>{t(r.label)}</strong>
              <span>{t(r.hint)}</span>
            </button>
          ))}
        </div>
        <Field label={t('Full name')} error={errors.name}>
          <Input value={form.name} onChange={set('name')} required autoComplete="name" />
        </Field>
        <div className="grid grid-2">
          <Field label={t('Email')} error={errors.email}>
            <Input type="email" value={form.email} onChange={set('email')} required autoComplete="email" />
          </Field>
          <Field label={t('Phone (optional)')} error={errors.phone}>
            <Input value={form.phone} onChange={set('phone')} placeholder="+963 9xx xxx xxx" autoComplete="tel" />
          </Field>
        </div>
        <div className="grid grid-2">
          <Field label={t('Password')} error={errors.password}>
            <Input type="password" value={form.password} onChange={set('password')} required autoComplete="new-password" />
          </Field>
          <Field label={t('Confirm password')}>
            <Input type="password" value={form.password_confirmation} onChange={set('password_confirmation')} required autoComplete="new-password" />
          </Field>
        </div>
        <PasswordRules password={form.password} />
        <ErrorBox message={Object.keys(errors).length ? null : error} />
        <Button type="submit" busy={busy} className="btn-block">
          {t('Create account')}
        </Button>
        <p className="muted center">
          {t('Already have an account?')} <Link to="/login">{t('Sign in')}</Link>
        </p>
      </form>
    </AuthShell>
  )
}

export function PasswordRules({ password }) {
  const { t } = usePrefs()
  const rules = [
    ['At least 8 characters', password.length >= 8],
    ['Upper and lower case letters', /[a-z]/.test(password) && /[A-Z]/.test(password)],
    ['At least one number', /\d/.test(password)],
    ['At least one symbol', /[^A-Za-z0-9]/.test(password)],
  ]
  return (
    <ul className="pw-rules">
      {rules.map(([label, ok]) => (
        <li key={label} className={ok ? 'ok' : ''}>
          {ok ? '✓' : '○'} {t(label)}
        </li>
      ))}
    </ul>
  )
}

