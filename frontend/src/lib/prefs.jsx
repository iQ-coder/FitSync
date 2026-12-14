import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import ar from './ar'

/*
 * Language (English / Arabic with RTL) and theme (dark / light).
 * Strings are written in English inside t('...'); the Arabic dictionary maps
 * them, and any missing entry falls back to English.
 */

export const TIMEZONE = 'Asia/Damascus'
export const CURRENCY = 'SYP'

const PrefsContext = createContext(null)

function interpolate(text, vars) {
  if (!vars) return text
  return text.replace(/\{(\w+)\}/g, (_, k) => (vars[k] ?? `{${k}}`))
}

export function PrefsProvider({ children }) {
  const [lang, setLangState] = useState(() => localStorage.getItem('fitsync-lang') || 'en')
  const [theme, setThemeState] = useState(() => localStorage.getItem('fitsync-theme') || 'dark')

  useEffect(() => {
    document.documentElement.lang = lang
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr'
    localStorage.setItem('fitsync-lang', lang)
  }, [lang])

  useEffect(() => {
    document.documentElement.dataset.theme = theme
    localStorage.setItem('fitsync-theme', theme)
  }, [theme])

  const t = useCallback(
    (text, vars) => interpolate(lang === 'ar' ? ar[text] ?? text : text, vars),
    [lang]
  )

  const value = useMemo(() => {
    const locale = lang === 'ar' ? 'ar-SY' : 'en-GB'

    const fmt = (iso, options) => {
      if (!iso) return '—'
      const date = typeof iso === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(iso) ? new Date(`${iso}T12:00:00Z`) : new Date(iso)
      if (Number.isNaN(date.getTime())) return '—'
      return new Intl.DateTimeFormat(locale, { timeZone: TIMEZONE, ...options }).format(date)
    }

    return {
      lang,
      theme,
      t,
      setLang: setLangState,
      setTheme: setThemeState,
      toggleTheme: () => setThemeState((v) => (v === 'dark' ? 'light' : 'dark')),
      money: (n) => `${new Intl.NumberFormat(locale, { maximumFractionDigits: 0 }).format(Number(n || 0))} ${lang === 'ar' ? 'ل.س' : CURRENCY}`,
      number: (n, digits = 0) => new Intl.NumberFormat(locale, { maximumFractionDigits: digits }).format(Number(n || 0)),
      date: (iso) => fmt(iso, { day: 'numeric', month: 'short', year: 'numeric' }),
      shortDate: (iso) => fmt(iso, { day: 'numeric', month: 'short' }),
      time: (iso) => fmt(iso, { hour: '2-digit', minute: '2-digit' }),
      dateTime: (iso) => fmt(iso, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }),
      weekday: (iso) => fmt(iso, { weekday: 'long' }),
    }
  }, [lang, theme, t])

  return <PrefsContext.Provider value={value}>{children}</PrefsContext.Provider>
}

export function usePrefs() {
  return useContext(PrefsContext)
}

export function useT() {
  return useContext(PrefsContext).t
}

/** Today in the platform time zone as YYYY-MM-DD. */
export function todayISO() {
  return new Intl.DateTimeFormat('en-CA', { timeZone: TIMEZONE }).format(new Date())
}

export function shiftISO(iso, days) {
  const d = new Date(`${iso}T12:00:00Z`)
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

/** ISO weekday (1 = Monday) of a YYYY-MM-DD date. */
export function isoWeekday(iso) {
  const day = new Date(`${iso}T12:00:00Z`).getUTCDay()
  return day === 0 ? 7 : day
}

/** YYYY-MM-DD of an ISO timestamp in the platform time zone. */
export function dayKey(iso) {
  return new Intl.DateTimeFormat('en-CA', { timeZone: TIMEZONE }).format(new Date(iso))
}
