import { useCallback, useEffect, useRef, useState } from 'react'
import api, { errorMessage } from '../services/api'

/**
 * GET helper: const { data, loading, error, reload, fromCache } = useApi('/bookings', { scope: 'upcoming' })
 * Pass null as url to skip loading.
 */
export function useApi(url, params) {
  const [state, setState] = useState({ data: null, loading: Boolean(url), error: null, fromCache: false })
  const key = url ? `${url}|${JSON.stringify(params || {})}` : null
  const paramsRef = useRef(params)
  paramsRef.current = params

  const load = useCallback(async () => {
    if (!url) return
    setState((s) => ({ ...s, loading: true, error: null }))
    try {
      const res = await api.get(url, { params: paramsRef.current })
      setState({ data: res.data, loading: false, error: null, fromCache: Boolean(res.fromCache) })
    } catch (error) {
      setState((s) => ({ ...s, loading: false, error: errorMessage(error) }))
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key])

  useEffect(() => {
    load()
  }, [load])

  return { ...state, reload: load }
}

/** Wraps an async action with busy / error state. */
export function useAction() {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  const run = useCallback(async (fn) => {
    setBusy(true)
    setError(null)
    try {
      return await fn()
    } catch (e) {
      setError(errorMessage(e))
      throw e
    } finally {
      setBusy(false)
    }
  }, [])

  return { busy, error, setError, run }
}

export function useOnline() {
  const [online, setOnline] = useState(navigator.onLine)
  useEffect(() => {
    const on = () => setOnline(true)
    const off = () => setOnline(false)
    window.addEventListener('online', on)
    window.addEventListener('offline', off)
    return () => {
      window.removeEventListener('online', on)
      window.removeEventListener('offline', off)
    }
  }, [])
  return online
}

export function useInterval(fn, ms) {
  const ref = useRef(fn)
  ref.current = fn
  useEffect(() => {
    if (!ms) return undefined
    const id = setInterval(() => ref.current(), ms)
    return () => clearInterval(id)
  }, [ms])
}

/** Keeps the screen on while `on` is true, where the browser allows it (https or localhost). */
export function useWakeLock(on) {
  useEffect(() => {
    if (!on || !navigator.wakeLock) return undefined
    let lock = null
    let ended = false
    const request = async () => {
      if (document.hidden) return
      try {
        lock = await navigator.wakeLock.request('screen')
        if (ended) lock.release().catch(() => {})
      } catch {
        /* low battery or not allowed */
      }
    }
    request()
    document.addEventListener('visibilitychange', request) // the lock is lost when the app is hidden
    return () => {
      ended = true
      document.removeEventListener('visibilitychange', request)
      lock?.release().catch(() => {})
    }
  }, [on])
}
