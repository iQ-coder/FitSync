import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Avatar, Button, Card, Textarea } from './ui'

/** The conversation under a workout, between the athlete and their trainers. `url` is the workout's API address. */
export default function WorkoutComments({ url, comments, canComment, onChange }) {
  const { t, dateTime } = usePrefs()
  const { user } = useAuth()
  const { toast } = useNotify()
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const trainer = user.role === 'trainer'

  if (!comments.length && !canComment) return null

  const run = async (request) => {
    setBusy(true)
    try {
      await request()
      await onChange()
      return true
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
      return false
    } finally {
      setBusy(false)
    }
  }

  const send = async (e) => {
    e.preventDefault()
    if (text.trim() && (await run(() => api.post(`${url}/comments`, { content: text })))) setText('')
  }

  return (
    <Card title={t('Comments')} subtitle={trainer ? t('The athlete gets a notification.') : t('Your trainer can see this workout and comment on it.')}>
      {comments.length > 0 && (
        <ul className="plain-list comment-list">
          {comments.map((c) => (
            <li key={c.comment_id} className="comment">
              <Avatar name={c.author || '?'} src={c.author_photo_url} size={32} />
              <div className="grow">
                <div className="row gap-sm wrap">
                  <strong>{c.author}</strong>
                  {c.by_trainer && <span className="superset-tag">{t('Trainer')}</span>}
                  <span className="muted small">{dateTime(c.created_at)}</span>
                </div>
                <p className="m0 comment-text" dir="auto">{c.content}</p>
              </div>
              {c.user_id === user.id && (
                <button type="button" className="icon-btn" disabled={busy} onClick={() => run(() => api.delete(`/workout-comments/${c.comment_id}`))} aria-label={t('Delete comment')} title={t('Delete comment')}>
                  ✕
                </button>
              )}
            </li>
          ))}
        </ul>
      )}
      {canComment && (
        <form className="stack" onSubmit={send}>
          <Textarea value={text} maxLength={1000} rows={2} onChange={(e) => setText(e.target.value)} placeholder={t('Write a comment...')} aria-label={t('Write a comment...')} />
          <div>
            <Button type="submit" busy={busy} disabled={!text.trim()}>
              {t('Send')}
            </Button>
          </div>
        </form>
      )}
    </Card>
  )
}
