/*
 * Sounds and notifications for the end of a rest.
 *
 * The beeps are booked with the browser's audio clock when the rest starts, so
 * they stay on time even when the tab is in the background and timers are slowed.
 */
import { hasValues } from './workout'

const SOUND_KEY = 'fitsync-rest-sound'
let ctx = null

export const soundOn = () => localStorage.getItem(SOUND_KEY) !== 'off'
export const setSoundOn = (on) => localStorage.setItem(SOUND_KEY, on ? 'on' : 'off')

/** Call from a tap: browsers only allow sound and the permission question after one. */
export function prepareAlerts() {
  try {
    const Ctx = window.AudioContext || window.webkitAudioContext
    if (Ctx) ctx ||= new Ctx()
    if (ctx?.state === 'suspended') ctx.resume().catch(() => {})
  } catch {
    /* sound is optional */
  }
  if ('Notification' in window && Notification.permission === 'default') Promise.resolve(Notification.requestPermission()).catch(() => {})
}

/** Three short ticks, then two long beeps at the end. Returns a function that cancels them. */
export function bookBeeps(seconds) {
  if (!ctx || !soundOn()) return () => {}
  const end = ctx.currentTime + Math.max(0, seconds)
  const nodes = []
  const beep = (at, length, pitch, volume) => {
    if (at < ctx.currentTime) return
    const osc = ctx.createOscillator()
    const gain = ctx.createGain()
    osc.frequency.value = pitch
    gain.gain.setValueAtTime(0.0001, at)
    gain.gain.exponentialRampToValueAtTime(volume, at + 0.02)
    gain.gain.exponentialRampToValueAtTime(0.0001, at + length)
    osc.connect(gain).connect(ctx.destination)
    osc.start(at)
    osc.stop(at + length + 0.05)
    nodes.push(osc)
  }
  for (const s of [3, 2, 1]) beep(end - s, 0.12, 660, 0.15)
  beep(end, 0.35, 990, 0.35)
  beep(end + 0.45, 0.5, 990, 0.35)
  return () =>
    nodes.forEach((n) => {
      try {
        n.stop()
      } catch {
        /* already finished */
      }
    })
}

export function vibrate() {
  try {
    navigator.vibrate?.([300, 120, 300, 120, 500])
  } catch {
    /* not supported */
  }
}

/** System notification, only when the app is not on screen. */
export async function notifyHidden(title, body) {
  if (!document.hidden || !('Notification' in window) || Notification.permission !== 'granted') return
  const options = { body, tag: 'fitsync-rest', renotify: true, icon: `${import.meta.env.BASE_URL}favicon.svg`, data: { path: '/workouts/live' } }
  try {
    // Phones only allow notifications through the service worker.
    const sw = await navigator.serviceWorker?.getRegistration()
    if (sw) {
      await sw.showNotification(title, options)
      return
    }
    const n = new Notification(title, options)
    n.onclick = () => {
      window.focus()
      window.location.hash = '/workouts/live'
      n.close()
    }
  } catch {
    /* the sound and the in-app alert still work */
  }
}

/** The set to do after resting: { ex, set, number }. Stays on the same exercise or superset first. */
export function nextSet(workout, key) {
  const list = workout.exercises
  const at = Math.max(0, list.findIndex((e) => e.key === key))
  const group = list[at]?.superset_group
  const same = list.filter((e) => e.key === key || (group && e.superset_group === group))
  // In a superset the exercise with the fewest finished sets is next.
  const done = (e) => e.sets.filter((s) => s.done).length
  same.sort((a, b) => done(a) - done(b))
  for (const ex of [...same, ...list.slice(at + 1), ...list.slice(0, at)]) {
    const i = ex.sets.findIndex((s) => !s.done)
    if (i >= 0) return { ex, set: hasValues(ex.sets[i], ex.tracking) ? ex.sets[i] : null, number: i + 1 }
  }
  return null
}
