import { useEffect, useRef, useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi, useInterval } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { navigate, useLocation } from '../lib/router'
import { ROLE_LABELS } from '../components/Layout'
import { Avatar, Button, Empty, Page, Select } from '../components/ui'

function Thread({ userId, onSent }) {
  const { user } = useAuth()
  const { t, dateTime } = usePrefs()
  const { toast } = useNotify()
  const thread = useApi(`/messages/${userId}`)
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const bottom = useRef(null)
  useInterval(thread.reload, 5000)

  const messages = thread.data?.data || []
  const count = messages.length

  useEffect(() => {
    bottom.current?.scrollIntoView({ block: 'end' })
  }, [count])

  const send = async (e) => {
    e.preventDefault()
    if (!text.trim()) return
    setBusy(true)
    try {
      await api.post('/messages', { receiver_id: Number(userId), content: text.trim() })
      setText('')
      thread.reload()
      onSent()
    } catch (err) {
      toast(t(errorMessage(err)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const other = thread.data?.user

  return (
    <div className="thread">
      <div className="thread-head">
        {other && (
          <>
            <Avatar name={other.name} src={other.photo_url} size={36} />
            <div>
              <strong>{other.name}</strong>
              <div className="muted small">{t(ROLE_LABELS[other.role] || '')}</div>
            </div>
          </>
        )}
      </div>
      <div className="thread-body">
        {messages.length === 0 && !thread.loading && <p className="muted center">{t('No messages yet. Say hello!')}</p>}
        {messages.map((m) => (
          <div key={m.message_id} className={`bubble ${m.sender_id === user.id ? 'mine' : ''}`}>
            <p>{m.content}</p>
            <small>{dateTime(m.sent_at)}</small>
          </div>
        ))}
        <div ref={bottom} />
      </div>
      {thread.data && !thread.data.can_message ? (
        <p className="muted small pad">{t('You cannot message this user.')}</p>
      ) : (
        <form className="thread-input" onSubmit={send}>
          <input className="input" value={text} onChange={(e) => setText(e.target.value)} placeholder={t('Write a message...')} maxLength={2000} />
          <Button type="submit" busy={busy}>
            {t('Send')}
          </Button>
        </form>
      )}
    </div>
  )
}

export default function Messages() {
  const { t, shortDate } = usePrefs()
  const { query } = useLocation()
  const active = query.get('user')
  const conversations = useApi('/conversations')
  const contacts = useApi('/contacts')
  useInterval(conversations.reload, 15000)

  const list = conversations.data?.data || []
  const known = new Set(list.map((c) => c.user.id))
  const fresh = (contacts.data?.data || []).filter((c) => !known.has(c.id))

  return (
    <Page eyebrow={t('INBOX')} title={t('Messages')}>
      <div className={`messenger ${active ? 'has-active' : ''}`}>
        <aside className="conversations">
          {fresh.length > 0 && (
            <Select value="" onChange={(e) => e.target.value && navigate(`/messages?user=${e.target.value}`)}>
              <option value="">+ {t('New conversation')}</option>
              {fresh.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name} ({t(ROLE_LABELS[c.role] || '')})
                </option>
              ))}
            </Select>
          )}
          {list.length === 0 && <p className="muted small pad">{t('No conversations yet.')}</p>}
          {list.map((c) => (
            <button
              type="button"
              key={c.user.id}
              className={`conversation ${String(c.user.id) === active ? 'active' : ''}`}
              onClick={() => navigate(`/messages?user=${c.user.id}`)}
            >
              <Avatar name={c.user.name} src={c.user.photo_url} size={38} />
              <div className="grow">
                <div className="row between">
                  <strong>{c.user.name}</strong>
                  <small className="muted">{shortDate(c.last_message.sent_at)}</small>
                </div>
                <div className="row between">
                  <span className="muted small ellipsis">{c.last_message.content}</span>
                  {c.unread_count > 0 && <span className="bell-count static">{c.unread_count}</span>}
                </div>
              </div>
            </button>
          ))}
        </aside>
        <section className="thread-pane">
          {active ? (
            <>
              <button type="button" className="link-btn back-link" onClick={() => navigate('/messages')}>
                ← {t('Conversations')}
              </button>
              <Thread key={active} userId={active} onSent={conversations.reload} />
            </>
          ) : (
            <Empty icon="✉" title={t('Select a conversation')} text={t('Messages with your trainers, nutritionists, gyms and clients appear here.')} />
          )}
        </section>
      </div>
    </Page>
  )
}
