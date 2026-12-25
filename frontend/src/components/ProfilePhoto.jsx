import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useNotify } from '../lib/notify'
import { squarePhoto } from '../lib/photo'
import { usePrefs } from '../lib/prefs'
import { Avatar, Button } from './ui'

/** Add, change or remove your own profile photo. */
export default function ProfilePhoto() {
  const { user, setUser } = useAuth()
  const { t } = usePrefs()
  const { toast } = useNotify()
  const [busy, setBusy] = useState(null)

  const save = async (key, request) => {
    setBusy(key)
    try {
      const res = await request()
      setUser(res.data.user)
      toast(t(res.data.message))
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
    }
  }

  const choose = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    let photo
    setBusy('save')
    try {
      photo = await squarePhoto(file)
    } catch {
      setBusy(null)
      toast(t('This photo could not be read. Try another one.'), 'error')
      return
    }
    const form = new FormData()
    form.append('image', photo, 'photo.jpg')
    await save('save', () => api.post('/me/photo', form))
  }

  return (
    <div className="profile-photo">
      <Avatar name={user.name} src={user.photo_url} size={84} />
      <div className="stack-sm">
        <div className="row gap-sm wrap">
          <label className={`btn btn-ghost btn-sm file-btn ${busy ? 'is-busy' : ''}`}>
            {busy === 'save' && <span className="spinner spinner-sm" aria-hidden="true" />}
            {t(user.photo_url ? 'Change photo' : 'Add a photo')}
            <input type="file" accept="image/*" className="sr-file" disabled={Boolean(busy)} onChange={choose} />
          </label>
          {user.photo_url && (
            <Button size="sm" variant="subtle" busy={busy === 'remove'} disabled={Boolean(busy)} onClick={() => save('remove', () => api.delete('/me/photo'))}>
              {t('Remove photo')}
            </Button>
          )}
        </div>
        <span className="muted small">{t('Other people on FitSync can see your photo.')}</span>
      </div>
    </div>
  )
}
