import { useEffect, useState } from 'react'

/*
 * The workout in progress lives in localStorage until it is finished, so it
 * survives a refresh, a closed tab or a lost connection. Components stay in
 * sync through a window event.
 */

const EVENT = 'fitsync:live-workout'
const storageKey = () => `fitsync-live-workout:${localStorage.getItem('fitsync-user-id') || 'anon'}`

export const SET_TYPES = ['warmup', 'normal', 'drop', 'failure']
export const REST_OPTIONS = [0, 30, 45, 60, 90, 120, 150, 180, 240, 300]

let counter = 0
export const uid = () => `${Date.now().toString(36)}-${(counter++).toString(36)}-${Math.random().toString(36).slice(2, 6)}`

export function readLiveWorkout() {
  try {
    return JSON.parse(localStorage.getItem(storageKey()) || 'null')
  } catch {
    return null
  }
}

function write(workout) {
  if (workout) localStorage.setItem(storageKey(), JSON.stringify(workout))
  else localStorage.removeItem(storageKey())
  window.dispatchEvent(new Event(EVENT))
}

/** Apply a change to the workout in progress: updateLiveWorkout((w) => ({ ...w, title })) */
export function updateLiveWorkout(fn) {
  const current = readLiveWorkout()
  if (current) write(fn(current))
}

export function clearLiveWorkout() {
  write(null)
}

export function useLiveWorkout() {
  const [workout, setWorkout] = useState(readLiveWorkout)
  useEffect(() => {
    const sync = () => setWorkout(readLiveWorkout())
    window.addEventListener(EVENT, sync)
    window.addEventListener('storage', sync) // other tabs
    return () => {
      window.removeEventListener(EVENT, sync)
      window.removeEventListener('storage', sync)
    }
  }, [])
  return workout
}

/** A blank set; values are copied from `from` (the set above) when given. */
export function newSet(from = null, type = 'normal') {
  return {
    key: uid(),
    set_type: from?.set_type === 'warmup' ? 'normal' : from?.set_type || type,
    weight_kg: from?.weight_kg ?? '',
    reps: from?.reps ?? '',
    duration_seconds: from?.duration_seconds ?? '',
    distance_km: from?.distance_km ?? '',
    done: false,
  }
}

/** Exercise entry from the catalog (or a routine / plan item) with planned sets. */
export function newExercise(ex, sets = null, extra = {}) {
  const planned = (sets && sets.length ? sets : [{}]).map((s) => ({
    ...newSet(),
    set_type: s.set_type || 'normal',
    weight_kg: s.weight_kg ?? '',
    reps: s.reps ?? '',
    duration_seconds: s.duration_seconds ?? '',
    distance_km: s.distance_km ?? '',
  }))
  return {
    key: uid(),
    exercise_id: ex.exercise_id,
    name: ex.name,
    muscle_group: ex.muscle_group,
    muscles: ex.muscles, // known for exercises from the picker; others come with the previous sets
    equipment: ex.equipment,
    instructions: ex.instructions || null,
    video_url: ex.video_url || null, // the trainer's own video, when there is one
    tracking: ex.tracking || 'weight_reps',
    rest_seconds: ex.rest_seconds ?? 90,
    superset_group: ex.superset_group ?? null,
    notes: ex.notes || '',
    plan_exercise_id: null,
    sets: planned,
    ...extra,
  }
}

export function startLiveWorkout({ title, exercises = [], routine_id = null, training_plan_id = null }) {
  write({
    id: uid(),
    title,
    notes: '',
    started_at: new Date().toISOString(),
    routine_id,
    training_plan_id,
    exercises,
    rest: null,
  })
}

/** Default name from the time of day. */
export function defaultTitle(t, date = new Date()) {
  const h = date.getHours()
  if (h < 5) return t('Night workout')
  if (h < 12) return t('Morning workout')
  if (h < 17) return t('Afternoon workout')
  if (h < 22) return t('Evening workout')
  return t('Night workout')
}

// ------------------------------------------------------------------ numbers

export const num = (v) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v))

export function setVolume(s) {
  return (num(s.weight_kg) || 0) * (num(s.reps) || 0)
}

export function totals(workout) {
  let volume = 0
  let done = 0
  let pending = 0
  for (const ex of workout?.exercises || []) {
    for (const s of ex.sets) {
      if (s.done) {
        done++
        volume += setVolume(s)
      } else if (hasValues(s, ex.tracking)) {
        pending++
      }
    }
  }
  return { volume, done, pending }
}

/**
 * Muscles of the ticked working sets: 1 per main muscle, 0.5 per helper.
 * Same rule and shape as the server's Muscles::tally. map: exercise id -> [main, helpers]
 */
export function liveMuscles(workout, map = {}) {
  const sets = {}
  for (const ex of workout?.exercises || []) {
    const done = ex.sets.filter((s) => s.done && s.set_type !== 'warmup').length
    if (!done) continue
    const [main, helpers] = ex.muscles || map[ex.exercise_id] || [[], []]
    for (const m of main) sets[m] = (sets[m] || 0) + done
    for (const m of helpers) sets[m] = (sets[m] || 0) + done / 2
  }
  return Object.entries(sets)
    .map(([muscle, n]) => ({ muscle, sets: n }))
    .sort((a, b) => b.sets - a.sets)
}

export function hasValues(s, tracking) {
  if (tracking === 'duration') return num(s.duration_seconds) !== null
  if (tracking === 'distance_time') return num(s.distance_km) !== null || num(s.duration_seconds) !== null
  return num(s.reps) !== null
}

/** 1:05:09 or 45:09 */
export function clock(seconds) {
  const s = Math.max(0, Math.floor(seconds))
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  const sec = String(s % 60).padStart(2, '0')
  return h ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${m}:${sec}`
}

/** "1h 5m" / "45m" / "40s" */
export function durationLabel(seconds, t) {
  const s = Math.round(seconds || 0)
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  if (h) return t('{h}h {m}m', { h, m })
  if (m) return t('{m}m', { m })
  return t('{s}s', { s })
}

/** "2:30" -> 150, "90" -> 90 (seconds), "" -> "" */
export function parseClock(text) {
  const v = String(text).trim()
  if (!v) return ''
  if (/^\d+$/.test(v)) return Number(v)
  const parts = v.split(':').map((p) => Number(p))
  if (parts.some((p) => Number.isNaN(p))) return ''
  return parts.reduce((acc, p) => acc * 60 + p, 0)
}

/** Short text for a set, e.g. "60 kg × 8", "+10 kg × 8", "8 reps", "1:30", "3.2 km · 20:00". */
export function setLabel(s, tracking, t, number = (n) => n) {
  if (!s) return '—'
  const w = num(s.weight_kg)
  const r = num(s.reps)
  if (tracking === 'duration') return num(s.duration_seconds) !== null ? clock(s.duration_seconds) : '—'
  if (tracking === 'distance_time') {
    const parts = []
    if (num(s.distance_km) !== null) parts.push(t('{n} km', { n: number(s.distance_km, 2) }))
    if (num(s.duration_seconds) !== null) parts.push(clock(s.duration_seconds))
    return parts.join(' · ') || '—'
  }
  if (tracking === 'reps') {
    if (r === null) return '—'
    return w ? `+${number(w, 2)} ${t('kg')} × ${r}` : t('{n} reps', { n: r })
  }
  if (r === null && w === null) return '—'
  return `${number(w ?? 0, 2)} ${t('kg')} × ${r ?? 0}`
}

/** Label shown in the SET column: 1, 2, 3 for working sets; W / D / F for the others. */
export function setBadges(sets) {
  let n = 0
  return sets.map((s) => {
    if (s.set_type === 'warmup') return 'W'
    if (s.set_type === 'drop') return 'D'
    if (s.set_type === 'failure') return 'F'
    n += 1
    return String(n)
  })
}

/** Payload for POST /workouts from the workout in progress. */
export function toPayload(workout) {
  return {
    title: workout.title,
    notes: workout.notes || null,
    started_at: workout.started_at,
    finished_at: new Date().toISOString(),
    routine_id: workout.routine_id,
    training_plan_id: workout.training_plan_id,
    exercises: workout.exercises.map((ex) => ({
      exercise_id: ex.exercise_id,
      plan_exercise_id: ex.plan_exercise_id,
      rest_seconds: ex.rest_seconds,
      superset_group: ex.superset_group,
      notes: ex.notes || null,
      sets: ex.sets.map((s) => ({
        set_type: s.set_type,
        weight_kg: num(s.weight_kg),
        reps: num(s.reps),
        duration_seconds: num(s.duration_seconds),
        distance_km: num(s.distance_km),
        is_completed: Boolean(s.done),
      })),
    })),
  }
}

/** Short beep + vibration when the rest timer ends. */
export function restDoneSignal() {
  try {
    navigator.vibrate?.([200, 100, 200])
    const Ctx = window.AudioContext || window.webkitAudioContext
    if (!Ctx) return
    const ctx = new Ctx()
    const beep = (at) => {
      const o = ctx.createOscillator()
      const g = ctx.createGain()
      o.frequency.value = 880
      g.gain.setValueAtTime(0.0001, ctx.currentTime + at)
      g.gain.exponentialRampToValueAtTime(0.25, ctx.currentTime + at + 0.02)
      g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + at + 0.25)
      o.connect(g).connect(ctx.destination)
      o.start(ctx.currentTime + at)
      o.stop(ctx.currentTime + at + 0.3)
    }
    beep(0)
    beep(0.35)
    setTimeout(() => ctx.close(), 1200)
  } catch {
    /* sound is optional */
  }
}
