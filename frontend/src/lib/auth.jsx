import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { dropPush } from './push'
import api, { clearCache, getToken, setToken } from '../services/api'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => {
    const saved = localStorage.getItem('fitsync-user')
    return saved && getToken() ? JSON.parse(saved) : null
  })
  const [ready, setReady] = useState(!getToken())

  const saveUser = useCallback((u) => {
    setUser(u)
    if (u) {
      localStorage.setItem('fitsync-user', JSON.stringify(u))
      localStorage.setItem('fitsync-user-id', String(u.id))
    } else {
      localStorage.removeItem('fitsync-user')
      localStorage.removeItem('fitsync-user-id')
    }
  }, [])

  const signOutLocal = useCallback(() => {
    setToken(null)
    clearCache()
    saveUser(null)
  }, [saveUser])

  const refresh = useCallback(async () => {
    if (!getToken()) return null
    try {
      const res = await api.get('/me')
      saveUser(res.data.user)
      return res.data.user
    } catch (error) {
      if (error.response?.status === 401 || error.response?.status === 403) signOutLocal()
      return null
    } finally {
      setReady(true)
    }
  }, [saveUser, signOutLocal])

  useEffect(() => {
    refresh()
  }, [refresh])

  useEffect(() => {
    const onUnauthorized = () => signOutLocal()
    window.addEventListener('fitsync:unauthorized', onUnauthorized)
    return () => window.removeEventListener('fitsync:unauthorized', onUnauthorized)
  }, [signOutLocal])

  // The login is shared by all tabs. When another tab signs in or out, reload,
  // so this tab never shows one account while sending requests as another.
  useEffect(() => {
    const onStorage = (e) => {
      // 'token' is TOKEN_KEY in services/api.js; key is null after localStorage.clear()
      if (e.key === 'token' || e.key === null) window.location.reload()
    }
    window.addEventListener('storage', onStorage) // only fires for changes made by other tabs
    return () => window.removeEventListener('storage', onStorage)
  }, [])

  const value = useMemo(
    () => ({
      user,
      ready,
      role: user?.role,
      refresh,
      setUser: saveUser,
      /** Called with the payload of /otp/verify (or /login when OTP is off). */
      signIn: (payload) => {
        clearCache()
        setToken(payload.token)
        saveUser(payload.user)
        setReady(true)
      },
      signOut: async () => {
        try {
          await api.post('/logout')
        } catch {
          // Token may already be invalid; sign out locally anyway.
          await dropPush().catch(() => {})
        }
        signOutLocal()
      },
    }),
    [user, ready, refresh, saveUser, signOutLocal]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  return useContext(AuthContext)
}
