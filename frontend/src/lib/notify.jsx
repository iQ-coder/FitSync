import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import api from '../services/api'
import { useAuth } from './auth'

/*
 * Toasts + in-app notifications. The notification list is polled every
 * 20 seconds; new items pop up as a toast and, when the user allowed it,
 * as a browser notification (reminders, bookings, plan updates...).
 */

const NotifyContext = createContext(null)
const POLL_MS = 20000

export function NotifyProvider({ children }) {
  const { user } = useAuth()
  const [toasts, setToasts] = useState([])
  const [items, setItems] = useState([])
  const [unread, setUnread] = useState(0)
  const lastId = useRef(null)

  const dismiss = useCallback((id) => setToasts((list) => list.filter((t) => t.id !== id)), [])

  const toast = useCallback(
    (message, type = 'success') => {
      const id = Math.random().toString(36).slice(2)
      setToasts((list) => [...list.slice(-3), { id, message, type }])
      setTimeout(() => dismiss(id), 5000)
    },
    [dismiss]
  )

  const poll = useCallback(async () => {
    if (!user) return
    try {
      const res = await api.get('/notifications')
      if (res.fromCache) return
      const list = res.data.data || []
      setItems(list)
      setUnread(res.data.unread_count || 0)

      const newest = list[0]?.notification_id ?? 0
      if (lastId.current !== null) {
        list
          .filter((n) => n.notification_id > lastId.current && !n.is_read)
          .reverse()
          .forEach((n) => {
            toast(`${n.title}: ${n.message}`, 'info')
            if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
              try {
                new Notification(n.title, { body: n.message, tag: `fitsync-${n.notification_id}` })
              } catch {
                // Some browsers only allow notifications from a service worker.
              }
            }
          })
      }
      lastId.current = Math.max(newest, lastId.current ?? 0)
    } catch {
      // Offline or signed out: try again on the next tick.
    }
  }, [user, toast])

  useEffect(() => {
    lastId.current = null
    setItems([])
    setUnread(0)
    if (!user) return undefined
    poll()
    const id = setInterval(poll, POLL_MS)
    return () => clearInterval(id)
  }, [user, poll])

  const markRead = useCallback(async (id) => {
    await api.post(`/notifications/${id}/read`)
    setItems((list) => list.map((n) => (n.notification_id === id ? { ...n, is_read: true } : n)))
    setUnread((u) => Math.max(0, u - 1))
  }, [])

  const markAllRead = useCallback(async () => {
    await api.post('/notifications/read-all')
    setItems((list) => list.map((n) => ({ ...n, is_read: true })))
    setUnread(0)
  }, [])

  const remove = useCallback(async (id) => {
    await api.delete(`/notifications/${id}`)
    setItems((list) => list.filter((n) => n.notification_id !== id))
    poll()
  }, [poll])

  const value = useMemo(
    () => ({ toast, toasts, dismiss, items, unread, poll, markRead, markAllRead, remove }),
    [toast, toasts, dismiss, items, unread, poll, markRead, markAllRead, remove]
  )

  return <NotifyContext.Provider value={value}>{children}</NotifyContext.Provider>
}

export function useNotify() {
  return useContext(NotifyContext)
}
