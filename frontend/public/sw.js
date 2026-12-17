/*
 * FitSync service worker: keeps the app shell (HTML, JS, CSS, fonts, icons)
 * available offline. API data is cached separately by the app itself, so
 * requests to the API are never intercepted here.
 */
const CACHE = 'fitsync-shell-v2'
// During development files change all the time: store nothing.
const DEV = self.location.search === '?dev'

self.addEventListener('install', (event) => {
  if (DEV) return self.skipWaiting()
  event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(['./', './index.html'])).then(() => self.skipWaiting()))
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  )
})

self.addEventListener('fetch', (event) => {
  const { request } = event
  if (DEV || request.method !== 'GET') return

  const url = new URL(request.url)
  const sameOrigin = url.origin === self.location.origin
  const isFont = url.hostname.endsWith('fonts.googleapis.com') || url.hostname.endsWith('fonts.gstatic.com')
  if (!sameOrigin && !isFont) return
  // Online, the API has the same address as the app: never store private or changing data.
  if (sameOrigin && /^\/(api|storage|up)(\/|$)/.test(url.pathname)) return

  // Pages: network first, fall back to the cached shell.
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request)
        .then((res) => {
          const copy = res.clone()
          caches.open(CACHE).then((c) => c.put('./index.html', copy))
          return res
        })
        .catch(() => caches.match('./index.html'))
    )
    return
  }

  // Static assets: cache first (file names are content-hashed).
  event.respondWith(
    caches.match(request).then(
      (hit) =>
        hit ||
        fetch(request).then((res) => {
          if (res.ok || res.type === 'opaque') {
            const copy = res.clone()
            caches.open(CACHE).then((c) => c.put(request, copy))
          }
          return res
        })
    )
  )
})

// A message from the server (backend: PushSender). Works while FitSync is closed.
self.addEventListener('push', (event) => {
  let n
  try {
    n = event.data.json()
  } catch {
    n = { title: 'FitSync', body: 'You have a new notification.', path: '/notifications' }
  }
  event.waitUntil(
    self.clients.matchAll({ type: 'window' }).then((list) => {
      // FitSync is on the screen and shows the message itself. Apple requires a notification every time.
      const apple = /iPhone|iPad|Macintosh/.test(self.navigator.userAgent) && !/Chrome|Firefox/.test(self.navigator.userAgent)
      if (!n.test && !apple && list.some((c) => c.visibilityState === 'visible')) return undefined
      return self.registration.showNotification(n.title, {
        body: n.body,
        tag: n.id ? `fitsync-${n.id}` : undefined,
        icon: new URL('icons/icon-192.png', self.registration.scope).href,
        data: { path: n.path, id: n.id },
      })
    })
  )
})

// Notification tapped (from the server, or the end of a rest): open FitSync on the right page.
self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const { path = '/', id } = event.notification.data || {}
  const url = new URL(`./#${path}${id ? `${path.includes('?') ? '&' : '?'}n=${id}` : ''}`, self.registration.scope).href
  event.waitUntil(
    self.clients.matchAll({ type: 'window' }).then(async (list) => {
      if (!list.length) return self.clients.openWindow(url)
      const client = await list[0].focus()
      return client.postMessage({ type: 'open-notification', path, id })
    })
  )
})
