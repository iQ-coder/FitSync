import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi, useInterval, useWakeLock } from '../lib/hooks'
import { prepareAlerts, setSoundOn, soundOn } from '../lib/restTimer'
import { todayISO, usePrefs } from '../lib/prefs'
import { weightHint } from '../lib/weightHint'
import { useNotify } from '../lib/notify'
import { navigate } from '../lib/router'
import { Button, Empty, Field, Input, Modal, Textarea } from '../components/ui'
import ExerciseBlock from '../components/ExerciseBlock'
import ExercisePicker from '../components/ExercisePicker'
import BodyMap, { MiniBody } from '../components/BodyMap'
import {
  clearLiveWorkout,
  clock,
  liveMuscles,
  newExercise,
  toPayload,
  totals,
  updateLiveWorkout,
  useLiveWorkout,
} from '../lib/workout'

/** Sets on one muscle that give the strongest colour while training. */
const LIVE_FULL_AT = 4

const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'

/** Superset letters in order of first appearance: group 7 -> "A", group 3 -> "B"... */
export function supersetLetters(exercises) {
  const map = {}
  for (const ex of exercises) {
    if (ex.superset_group && !(ex.superset_group in map)) map[ex.superset_group] = LETTERS[Object.keys(map).length % 26]
  }
  return map
}

/**
 * Shared editing helpers for a list of exercises (live workout and routine editor).
 * setExercises takes a function of the latest list.
 */
export function exerciseListActions(setExercises) {
  return {
    change: (key, fn) => setExercises((list) => list.map((e) => (e.key === key ? fn(e) : e))),
    remove: (key) =>
      setExercises((list) => {
        const group = list.find((e) => e.key === key)?.superset_group
        const rest = list.filter((e) => e.key !== key)
        // A superset needs two exercises: removing one of a pair dissolves it.
        const alone = group && rest.filter((e) => e.superset_group === group).length < 2
        return alone ? rest.map((e) => (e.superset_group === group ? { ...e, superset_group: null } : e)) : rest
      }),
    move: (i, dir) =>
      setExercises((list) => {
        const j = i + dir
        if (j < 0 || j >= list.length) return list
        const next = [...list]
        ;[next[i], next[j]] = [next[j], next[i]]
        return next
      }),
    toggleSuperset: (i) =>
      setExercises((list) => {
        const group = list[i].superset_group
        if (group) {
          // A superset needs two exercises: leaving a pair dissolves it.
          const dissolve = list.filter((e) => e.superset_group === group).length <= 2
          return list.map((e, k) => (k === i || (dissolve && e.superset_group === group) ? { ...e, superset_group: null } : e))
        }
        const target = list[i + 1]?.superset_group || Math.max(0, ...list.map((e) => e.superset_group || 0)) + 1
        return list.map((e, k) => (k === i || k === i + 1 ? { ...e, superset_group: target } : e))
      }),
  }
}

export default function LiveWorkout() {
  const { t, number } = usePrefs()
  const { toast } = useNotify()
  const workout = useLiveWorkout()
  const [now, setNow] = useState(() => Date.now())
  const [picker, setPicker] = useState(null) // { replaceKey: key or null }
  const [finishing, setFinishing] = useState(false)
  const [confirmPending, setConfirmPending] = useState(false)
  const [confirmDiscard, setConfirmDiscard] = useState(false)
  const [saving, setSaving] = useState(false)
  const [showMuscles, setShowMuscles] = useState(false)

  useInterval(() => setNow(Date.now()), 1000)

  const ids = workout ? [...new Set(workout.exercises.map((e) => e.exercise_id))].join(',') : ''
  const previous = useApi(ids ? '/workouts/previous' : null, ids ? { exercise_ids: ids } : undefined)

  useWakeLock(Boolean(workout))

  // Rest timer: ends_at is stored with the workout, so it survives a refresh. RestAlert ends it.
  const rest = workout?.rest
  const restLeft = rest ? Math.min(rest.total, Math.ceil((rest.ends_at - now) / 1000)) : 0
  const [sound, setSound] = useState(soundOn)
  const toggleSound = () => {
    setSoundOn(!sound)
    setSound(!sound)
    prepareAlerts()
    updateLiveWorkout((w) => (w.rest ? { ...w, rest: { ...w.rest, muted: sound } } : w)) // books or cancels the beeps
  }

  if (!workout) {
    return (
      <Empty
        icon="🏋"
        title={t('No workout in progress')}
        text={t('Start an empty workout or one of your routines.')}
        action={<Button onClick={() => navigate('/workouts')}>{t('Go to workouts')}</Button>}
      />
    )
  }

  const elapsed = (now - new Date(workout.started_at).getTime()) / 1000
  const { volume, done, pending } = totals(workout)
  const letters = supersetLetters(workout.exercises)
  const muscles = liveMuscles(workout, previous.data?.muscles)
  const setExercises = (fn) => updateLiveWorkout((w) => ({ ...w, exercises: fn(w.exercises) }))
  const actions = exerciseListActions(setExercises)

  const startRest = (ex) => {
    if (!ex.rest_seconds) return
    // In a superset, rest only after the last exercise of the round.
    const list = workout.exercises
    const i = list.findIndex((e) => e.key === ex.key)
    if (ex.superset_group && list[i + 1]?.superset_group === ex.superset_group) return
    prepareAlerts()
    updateLiveWorkout((w) => ({ ...w, rest: { key: ex.key, ends_at: Date.now() + ex.rest_seconds * 1000, total: ex.rest_seconds, muted: !sound } }))
  }

  const adjustRest = (delta) =>
    updateLiveWorkout((w) => (w.rest ? { ...w, rest: { ...w.rest, ends_at: w.rest.ends_at + delta * 1000, total: Math.max(1, w.rest.total + delta) } } : w))

  const addExercises = (picked) => {
    if (picker?.replaceKey) {
      const ex = picked[0]
      setExercises((list) =>
        list.map((e) =>
          e.key === picker.replaceKey ? { ...newExercise(ex), key: e.key, rest_seconds: e.rest_seconds, superset_group: e.superset_group } : e,
        ),
      )
    } else {
      setExercises((list) => [...list, ...picked.map((ex) => newExercise(ex))])
    }
  }

  const askFinish = () => {
    if (done === 0) {
      toast(t('Complete at least one set before finishing the workout.'), 'error')
      return
    }
    if (pending > 0) setConfirmPending(true)
    else setFinishing(true)
  }

  const save = async () => {
    setSaving(true)
    try {
      const res = await api.post('/workouts', toPayload(workout))
      sessionStorage.setItem(`fitsync-records:${res.data.data.session_id}`, JSON.stringify(res.data.records || []))
      clearLiveWorkout()
      toast(res.data.weekly_goal_reached ? `🔥 ${t('Workout saved. You reached your weekly goal!')}` : t('Workout saved.'))
      navigate(`/workouts/${res.data.data.session_id}`)
    } catch (e) {
      // Nothing is lost: the workout stays on this device until it is saved.
      toast(t(errorMessage(e)), 'error')
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="live-workout">
      <div className="live-head card">
        <div className="grow">
          <input
            className="live-title"
            value={workout.title}
            maxLength={120}
            onChange={(e) => updateLiveWorkout((w) => ({ ...w, title: e.target.value }))}
            aria-label={t('Workout name')}
          />
          <div className="live-stats">
            <span>
              <small>{t('Duration')}</small>
              <strong className="mono">{clock(elapsed)}</strong>
            </span>
            <span>
              <small>{t('Volume')}</small>
              <strong>
                {number(volume)} {t('kg')}
              </strong>
            </span>
            <span>
              <small>{t('Sets')}</small>
              <strong>{done}</strong>
            </span>
          </div>
        </div>
        <div className="row gap-sm">
          <button type="button" className="mini-body-btn" onClick={() => setShowMuscles(true)} aria-label={t('Muscles trained')} title={t('Muscles trained')}>
            <MiniBody muscles={muscles} fullAt={LIVE_FULL_AT} />
          </button>
          <Button onClick={askFinish}>{t('Finish')}</Button>
        </div>
      </div>

      {workout.exercises.length === 0 ? (
        <Empty icon="➕" title={t('Get started')} text={t('Add an exercise to start your workout.')} />
      ) : (
        <div className="stack">
          {workout.exercises.map((ex, i) => (
            <ExerciseBlock
              key={ex.key}
              ex={ex}
              index={i}
              count={workout.exercises.length}
              previous={previous.data?.data?.[ex.exercise_id] || []}
              hint={weightHint(ex, previous.data?.data?.[ex.exercise_id] || [], previous.data?.dates?.[ex.exercise_id], todayISO())}
              supersetLabel={ex.superset_group ? letters[ex.superset_group] : null}
              onChange={(next) => actions.change(ex.key, next)}
              onRemove={() => actions.remove(ex.key)}
              onMove={(dir) => actions.move(i, dir)}
              onReplace={() => setPicker({ replaceKey: ex.key })}
              onToggleSuperset={() => actions.toggleSuperset(i)}
              onSetDone={(e) => startRest(e)}
            />
          ))}
        </div>
      )}

      <div className="live-actions">
        <Button onClick={() => setPicker({ replaceKey: null })}>+ {t('Add exercises')}</Button>
        <Button variant="ghost" className="danger-text" onClick={() => setConfirmDiscard(true)}>
          {t('Discard workout')}
        </Button>
      </div>

      {rest && restLeft > 0 && (
        <div className="rest-bar" role="timer" aria-live="off">
          <div className="rest-progress" style={{ width: `${Math.min(100, (restLeft / rest.total) * 100)}%` }} />
          <span className="muted small">{t('Rest')}</span>
          <strong className="mono rest-clock">{clock(restLeft)}</strong>
          <button type="button" onClick={() => adjustRest(-15)}>
            −15
          </button>
          <button type="button" onClick={() => adjustRest(15)}>
            +15
          </button>
          <button type="button" onClick={toggleSound} aria-pressed={sound} aria-label={t('Sound')} title={t('Sound')}>
            {sound ? '🔊' : '🔇'}
          </button>
          <button type="button" className="rest-skip" onClick={() => updateLiveWorkout((w) => ({ ...w, rest: null }))}>
            {t('Skip')}
          </button>
        </div>
      )}

      <ExercisePicker open={Boolean(picker)} single={Boolean(picker?.replaceKey)} onClose={() => setPicker(null)} onPick={addExercises} />

      <Modal open={showMuscles} title={t('Muscles trained')} onClose={() => setShowMuscles(false)}>
        {muscles.length === 0 && <p className="muted m0">{t('Tick your sets and the muscles you worked light up here.')}</p>}
        <BodyMap muscles={muscles} fullAt={LIVE_FULL_AT} />
      </Modal>

      <Modal
        open={confirmPending}
        title={t('Unfinished sets')}
        onClose={() => setConfirmPending(false)}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmPending(false)}>
              {t('Keep logging')}
            </Button>
            <Button
              onClick={() => {
                setConfirmPending(false)
                setFinishing(true)
              }}
            >
              {t('Finish anyway')}
            </Button>
          </>
        }
      >
        <p>{t('{n} sets have values but are not ticked. Only ticked sets are saved.', { n: pending })}</p>
      </Modal>

      <Modal
        open={confirmDiscard}
        title={t('Discard workout?')}
        onClose={() => setConfirmDiscard(false)}
        footer={
          <>
            <Button variant="ghost" onClick={() => setConfirmDiscard(false)}>
              {t('Cancel')}
            </Button>
            <Button
              variant="danger"
              onClick={() => {
                clearLiveWorkout()
                navigate('/workouts')
              }}
            >
              {t('Discard')}
            </Button>
          </>
        }
      >
        <p>{t('Everything logged in this workout will be lost.')}</p>
      </Modal>

      <Modal
        open={finishing}
        title={t('Save workout')}
        onClose={() => setFinishing(false)}
        footer={
          <Button onClick={save} busy={saving}>
            {t('Save workout')}
          </Button>
        }
      >
        <div className="stack">
          <div className="summary-stats">
            <div>
              <small>{t('Duration')}</small>
              <strong>{clock(elapsed)}</strong>
            </div>
            <div>
              <small>{t('Volume')}</small>
              <strong>
                {number(volume)} {t('kg')}
              </strong>
            </div>
            <div>
              <small>{t('Sets')}</small>
              <strong>{done}</strong>
            </div>
          </div>
          <Field label={t('Workout name')}>
            <Input value={workout.title} maxLength={120} onChange={(e) => updateLiveWorkout((w) => ({ ...w, title: e.target.value }))} />
          </Field>
          <Field label={t('How did it go?')}>
            <Textarea value={workout.notes} maxLength={2000} onChange={(e) => updateLiveWorkout((w) => ({ ...w, notes: e.target.value }))} />
          </Field>
        </div>
      </Modal>
    </div>
  )
}
