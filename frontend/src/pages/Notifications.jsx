import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { navigate } from '../lib/router'
import { PushCard } from '../components/PushSetting'
import { Button, Card, Empty, Page } from '../components/ui'

export default function Notifications() {
  const { t, dateTime } = usePrefs()
  const { items, unread, markRead, markAllRead, remove } = useNotify()

  return (
    <Page
      eyebrow={t('ACTIVITY')}
      title={t('Notifications')}
      subtitle={t('{n} unread', { n: unread })}
      actions={unread > 0 && <Button variant="ghost" onClick={markAllRead}>{t('Mark all read')}</Button>}
    >
      <PushCard />
      <Card>
        {items.length === 0 ? (
          <Empty icon="🔔" title={t('No notifications yet.')} />
        ) : (
          <div className="list">
            {items.map((n) => (
              <div key={n.notification_id} className={`notification ${n.is_read ? '' : 'unread'}`}>
                <div
                  className="grow clickable"
                  onClick={async () => {
                    if (!n.is_read) await markRead(n.notification_id).catch(() => {})
                    if (n.link) navigate(n.link)
                  }}
                >
                  <strong>{n.title}</strong>
                  <p className="m0">{n.message}</p>
                  <small className="muted">{dateTime(n.created_at)}</small>
                </div>
                <Button size="sm" variant="subtle" onClick={() => remove(n.notification_id)} aria-label={t('Delete')}>
                  ✕
                </Button>
              </div>
            ))}
          </div>
        )}
      </Card>
    </Page>
  )
}
