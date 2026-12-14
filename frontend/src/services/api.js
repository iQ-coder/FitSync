import axios from 'axios'

export const API_BASE = (import.meta.env.VITE_API_URL || 'http://127.0.0.1:8000/api').replace(/\/+$/, '')

const TOKEN_KEY = 'token'
const CACHE_PREFIX = 'fitsync-cache:'
const CACHE_LIMIT = 120

export const getToken = () => localStorage.getItem(TOKEN_KEY)
export const setToken = (token) => {
  if (token) localStorage.setItem(TOKEN_KEY, token)
  else localStorage.removeItem(TOKEN_KEY)
}

const api = axios.create({
  baseURL: API_BASE,
  headers: { Accept: 'application/json' },
  timeout: 20000,
})

api.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  const lang = localStorage.getItem('fitsync-lang')
  if (lang) config.headers['Accept-Language'] = lang
  return config
})

/*
 * Minimal-connectivity support: successful GET responses are kept in
 * localStorage (per signed-in user). When the network is down, the last
 * copy is returned and flagged with `fromCache`, so pages keep working
 * read-only while offline.
 */
function cacheKey(config) {
  const user = localStorage.getItem('fitsync-user-id') || 'guest'
  const params = config.params ? JSON.stringify(config.params) : ''
  return `${CACHE_PREFIX}${user}:${config.url}?${params}`
}

function remember(config, data) {
  try {
    localStorage.setItem(cacheKey(config), JSON.stringify({ at: Date.now(), data }))
  } catch {
    // Storage full: drop the oldest half of the cache and give up for this response.
    const keys = Object.keys(localStorage).filter((k) => k.startsWith(CACHE_PREFIX))
    keys.slice(0, Math.ceil(keys.length / 2)).forEach((k) => localStorage.removeItem(k))
  }
  const keys = Object.keys(localStorage).filter((k) => k.startsWith(CACHE_PREFIX))
  if (keys.length > CACHE_LIMIT) keys.slice(0, keys.length - CACHE_LIMIT).forEach((k) => localStorage.removeItem(k))
}

export function clearCache() {
  Object.keys(localStorage)
    .filter((k) => k.startsWith(CACHE_PREFIX))
    .forEach((k) => localStorage.removeItem(k))
}

api.interceptors.response.use(
  (response) => {
    const method = (response.config.method || 'get').toLowerCase()
    if (method === 'get' && response.config.responseType !== 'blob') remember(response.config, response.data)
    return response
  },
  (error) => {
    const config = error.config || {}
    const method = (config.method || 'get').toLowerCase()

    if (!error.response && method === 'get' && config.responseType !== 'blob') {
      const cached = localStorage.getItem(cacheKey(config))
      if (cached) {
        const { data, at } = JSON.parse(cached)
        return Promise.resolve({ data, status: 200, config, headers: {}, fromCache: true, cachedAt: at })
      }
    }

    if (error.response?.status === 401 && getToken()) {
      window.dispatchEvent(new CustomEvent('fitsync:unauthorized'))
    }

    return Promise.reject(error)
  }
)

/** Human readable message from an axios error (validation errors included). */
export function errorMessage(error, fallback = 'Something went wrong. Please try again.') {
  if (!error) return fallback
  if (!error.response) return 'You are offline or the server cannot be reached.'
  const data = error.response.data || {}
  if (data.errors) {
    const first = Object.values(data.errors)[0]
    if (Array.isArray(first) && first.length) return first[0]
  }
  return data.message || fallback
}

/** Field => first message map for forms. */
export function fieldErrors(error) {
  const errors = error?.response?.data?.errors || {}
  return Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]))
}

/** Downloads a protected file (Bearer token) and opens it. */
export async function downloadFile(url, filename) {
  const res = await api.get(url, { responseType: 'blob' })
  const href = URL.createObjectURL(res.data)
  const a = document.createElement('a')
  a.href = href
  a.download = filename || 'download'
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}

export default api
