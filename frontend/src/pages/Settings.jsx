import { useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useInstall } from '../lib/install'
import { useNotify } from '../lib/notify'
import { todayISO, usePrefs } from '../lib/prefs'
import { PasswordRules } from './Auth'
import { Alert, Button, Card, Field, Input, Page, Select, StatusBadge, Textarea } from '../components/ui'
import DataAccess from '../components/DataAccess'

function ProfileForm() {
  const { user, setUser } = useAuth()
  const { t, setLang } = usePrefs()
  const { toast } = useNotify()
  const p = user.profile || {}
  const [form, setForm] = useState({
    name: user.name || '',
    phone: user.phone || '',
    locale: user.locale || 'en',
    date_of_birth: p.date_of_birth || '',
    gender: p.gender || '',
    fitness_goals: p.fitness_goals || '',
    medical_conditions: p.medical_conditions || '',
    location: p.location || '',
    specialization: p.specialization || '',
    specialty: p.specialty || '',
    session_price: p.session_price ?? '',
    experience_years: p.experience_years ?? '',
    bio: p.bio || '',
  })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    const base = { name: form.name, phone: form.phone || null, locale: form.locale }
    const byRole = {
      athlete: {
        date_of_birth: form.date_of_birth || null,
        gender: form.gender || null,
        fitness_goals: form.fitness_goals || null,
        medical_conditions: form.medical_conditions || null,
        location: form.location || null,
      },
      trainer: {
        specialization: form.specialization || null,
        location: form.location || null,
        session_price: Number(form.session_price || 0),
        experience_years: Number(form.experience_years || 0),
        bio: form.bio || null,
      },
      nutritionist: {
        specialty: form.specialty || null,
        location: form.location || null,
        session_price: Number(form.session_price || 0),
        experience_years: Number(form.experience_years || 0),
        bio: form.bio || null,
      },
    }
    try {
      const res = await api.put('/me/profile', { ...base, ...(byRole[user.role] || {}) })
      setUser(res.data.user)
      setLang(res.data.user.locale)
      toast(t('Profile updated.'))
    } catch (err) {
      setErrors(fieldErrors(err))
      toast(t(errorMessage(err)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card title={t('Profile')} subtitle={user.email}>
      <form className="stack" onSubmit={submit}>
        <div className="grid grid-2">
          <Field label={t('Full name')} error={errors.name}>
            <Input value={form.name} onChange={set('name')} required />
          </Field>
          <Field label={t('Phone')} error={errors.phone}>
            <Input value={form.phone} onChange={set('phone')} placeholder="+963 9xx xxx xxx" />
          </Field>
        </div>
        <Field label={t('Language')}>
          <Select value={form.locale} onChange={set('locale')}>
            <option value="en">English</option>
            <option value="ar">العربية</option>
          </Select>
        </Field>

        {user.role === 'athlete' && (
          <>
            <div className="grid grid-3">
              <Field label={t('Date of birth')} error={errors.date_of_birth}>
                <Input type="date" max={todayISO()} value={form.date_of_birth} onChange={set('date_of_birth')} />
              </Field>
              <Field label={t('Gender')} error={errors.gender}>
                <Select value={form.gender} onChange={set('gender')}>
                  <option value="">—</option>
                  <option value="male">{t('Male')}</option>
                  <option value="female">{t('Female')}</option>
                </Select>
              </Field>
              <Field label={t('Goal')} error={errors.fitness_goals}>
                <Select value={form.fitness_goals} onChange={set('fitness_goals')}>
                  <option value="">—</option>
                  <option value="muscle_gain">{t('Muscle gain')}</option>
                  <option value="weight_loss">{t('Weight loss')}</option>
                  <option value="general_fitness">{t('General fitness')}</option>
                </Select>
              </Field>
            </div>
            <Field label={t('Location')} error={errors.location}>
              <Input value={form.location} onChange={set('location')} />
            </Field>
            <Field
              label={t('Medical conditions / injuries')}
              error={errors.medical_conditions}
              hint={t('Encrypted. Only you and your linked trainers and nutritionists can read it.')}
            >
              <Textarea value={form.medical_conditions} onChange={set('medical_conditions')} maxLength={2000} />
            </Field>
          </>
        )}

        {(user.role === 'trainer' || user.role === 'nutritionist') && (
          <>
            <div className="grid grid-2">
              <Field label={t('Specialty')} error={errors.specialization || errors.specialty}>
                <Input
                  value={user.role === 'trainer' ? form.specialization : form.specialty}
                  onChange={set(user.role === 'trainer' ? 'specialization' : 'specialty')}
                  placeholder={t(user.role === 'trainer' ? 'e.g. Strength' : 'e.g. Sports nutrition')}
                />
              </Field>
              <Field label={t('Location')} error={errors.location}>
                <Input value={form.location} onChange={set('location')} />
              </Field>
            </div>
            <div className="grid grid-2">
              <Field label={t('Session price (SYP)')} error={errors.session_price}>
                <Input type="number" min="0" value={form.session_price} onChange={set('session_price')} />
              </Field>
              <Field label={t('Years of experience')} error={errors.experience_years}>
                <Input type="number" min="0" max="80" value={form.experience_years} onChange={set('experience_years')} />
              </Field>
            </div>
            <Field label={t('Bio')} error={errors.bio}>
              <Textarea value={form.bio} onChange={set('bio')} maxLength={2000} />
            </Field>
          </>
        )}
        <div>
          <Button type="submit" busy={busy}>
            {t('Save profile')}
          </Button>
        </div>
      </form>
    </Card>
  )
}

function PasswordForm() {
  const { user, setUser } = useAuth()
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [form, setForm] = useState({ current_password: '', password: '', password_confirmation: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    try {
      const res = await api.put('/me/password', form)
      setUser(res.data.user)
      setForm({ current_password: '', password: '', password_confirmation: '' })
      toast(t('Password changed. Other devices were signed out.'))
    } catch (err) {
      setErrors(fieldErrors(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card title={t('Change password')} subtitle={t('Passwords expire every 180 days.')}>
      {user.password_expired && <Alert tone="warning">{t('Your password has expired. Please choose a new one.')}</Alert>}
      <form className="stack" onSubmit={submit}>
        <Field label={t('Current password')} error={errors.current_password}>
          <Input type="password" value={form.current_password} onChange={(e) => setForm({ ...form, current_password: e.target.value })} autoComplete="current-password" required />
        </Field>
        <Field label={t('New password')} error={errors.password}>
          <Input type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} autoComplete="new-password" required />
        </Field>
        <Field label={t('Confirm new password')}>
          <Input type="password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} autoComplete="new-password" required />
        </Field>
        <PasswordRules password={form.password} />
        <div>
          <Button type="submit" busy={busy}>
            {t('Update password')}
          </Button>
        </div>
      </form>
    </Card>
  )
}

function Appearance() {
  const { t, theme, setTheme, lang, setLang } = usePrefs()
  const { state: installState, install } = useInstall()
  const [perm, setPerm] = useState(() => ('Notification' in window ? Notification.permission : 'unsupported'))
  return (
    <Card title={t('Appearance & notifications')}>
      <div className="stack">
        <div className="row between">
          <span>{t('Theme')}</span>
          <div className="seg">
            <button type="button" className={theme === 'dark' ? 'active' : ''} onClick={() => setTheme('dark')}>☾ {t('Dark')}</button>
            <button type="button" className={theme === 'light' ? 'active' : ''} onClick={() => setTheme('light')}>☀ {t('Light')}</button>
          </div>
        </div>
        <div className="row between">
          <span>{t('Language')}</span>
          <div className="seg">
            <button type="button" className={lang === 'en' ? 'active' : ''} onClick={() => setLang('en')}>English</button>
            <button type="button" className={lang === 'ar' ? 'active' : ''} onClick={() => setLang('ar')}>العربية</button>
          </div>
        </div>
        <div className="row between">
          <span>{t('Browser notifications')}</span>
          {perm === 'granted' ? (
            <StatusBadge status="active" />
          ) : perm === 'default' ? (
            <Button size="sm" variant="ghost" onClick={() => Notification.requestPermission().then(setPerm)}>
              {t('Enable')}
            </Button>
          ) : (
            <span className="muted small">{t(perm === 'denied' ? 'Blocked in browser settings' : 'Not supported')}</span>
          )}
        </div>
        <div className="row between">
          <span>{t('Install the app')}</span>
          {installState === 'installed' ? (
            <StatusBadge status="installed" />
          ) : (
            installState === 'ready' && (
              <Button size="sm" variant="ghost" onClick={install}>
                {t('Install')}
              </Button>
            )
          )}
        </div>
        {installState === 'ios' && <p className="muted small m0">{t('In Safari, tap the Share button, then "Add to Home Screen".')}</p>}
        {installState === 'unavailable' && <p className="muted small m0">{t('Open the browser menu and choose "Install app" or "Add to Home screen".')}</p>}
      </div>
    </Card>
  )
}

function DeleteAccount() {
  const { t, date } = usePrefs()
  const { toast } = useNotify()
  const current = useApi('/me/deletion-request')
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const req = current.data?.data

  const submit = async () => {
    if (!window.confirm(t('Send a request to delete your account? Your personal data will be anonymised once approved.'))) return
    setBusy(true)
    try {
      await api.post('/me/deletion-request', { reason: reason || null })
      toast(t('Your request was sent to the administrators.'))
      current.reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card title={t('Delete account')} className="danger-zone">
      {req?.status === 'pending' ? (
        <p>
          {t('Deletion requested on {date}. An administrator will process it.', { date: date(req.requested_at) })} <StatusBadge status="pending" />
        </p>
      ) : (
        <div className="stack">
          {req?.status === 'rejected' && <p className="muted small">{t('Your previous request was declined.')}</p>}
          <Field label={t('Reason (optional)')}>
            <Textarea value={reason} onChange={(e) => setReason(e.target.value)} maxLength={1000} />
          </Field>
          <div>
            <Button variant="danger" onClick={submit} busy={busy}>
              {t('Request account deletion')}
            </Button>
          </div>
        </div>
      )}
    </Card>
  )
}

export default function Settings() {
  const { user } = useAuth()
  const { t } = usePrefs()
  return (
    <Page eyebrow={t('ACCOUNT')} title={t('Settings')}>
      <div className="grid grid-2-1">
        <ProfileForm />
        <div className="stack-lg">
          <Appearance />
          {user.role === 'athlete' && <DataAccess kind="trainers" />}
          {user.role === 'athlete' && <DataAccess kind="nutritionists" />}
          <PasswordForm />
          {user.role !== 'admin' && <DeleteAccount />}
        </div>
      </div>
    </Page>
  )
}
