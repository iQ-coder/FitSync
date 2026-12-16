import { useEffect, useRef, useState } from 'react'
import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { REST_OPTIONS, clock, newSet, num, parseClock, setBadges, setLabel } from '../lib/workout'
import { applyHint, hasOpenSets, hintApplied } from '../lib/weightHint'
import { ExerciseGuideButton } from './ExerciseGuide'
import { label } from './ExercisePicker'
import PlateCalculator from './PlateCalculator'

/** Column headings per tracking type. */
const COLUMNS = {
  weight_reps: [['weight_kg', 'KG'], ['reps', 'REPS']],
  reps: [['weight_kg', '+KG'], ['reps', 'REPS']],
  duration: [['duration_seconds', 'TIME']],
  distance_time: [['distance_km', 'KM'], ['duration_seconds', 'TIME']],
}

/**
 * One exercise with its set table.
 * mode "live":    previous column + ✓ to complete a set
 * mode "routine": planned sets only
 */
export default function ExerciseBlock({
  ex,
  index,
  count,
  mode = 'live',
  previous = [],
  hint = null,
  supersetLabel,
  onChange,
  onRemove,
  onMove,
  onReplace,
  onToggleSuperset,
  onSetDone,
}) {
  const { t, number } = usePrefs()
  const columns = COLUMNS[ex.tracking] || COLUMNS.weight_reps
  const badges = setBadges(ex.sets)
  const live = mode === 'live'
  const menu = useRef(null)
  const [shake, setShake] = useState(null)
  const [removed, setRemoved] = useState(null) // { set, at }: the last removed set, for "Undo"
  const undoTimer = useRef(null)
  useEffect(() => () => clearTimeout(undoTimer.current), [])

  // Changes are functions of the latest state, so quick taps never overwrite each other.
  const setSets = (fn) => onChange((e) => ({ ...e, sets: fn(e.sets) }))
  const patchSet = (key, patch) => setSets((sets) => sets.map((s) => (s.key === key ? { ...s, ...patch } : s)))
  const closeMenu = () => menu.current?.removeAttribute('open')

  const addSet = () => setSets((sets) => [...sets, newSet(sets[sets.length - 1])])

  const removeSet = (set, at) => {
    setSets((sets) => sets.filter((s) => s.key !== set.key))
    setRemoved({ set, at })
    clearTimeout(undoTimer.current)
    undoTimer.current = setTimeout(() => setRemoved(null), 8000)
  }

  const undoRemove = () => {
    clearTimeout(undoTimer.current)
    setSets((sets) => (sets.some((s) => s.key === removed.set.key) ? sets : [...sets.slice(0, removed.at), removed.set, ...sets.slice(removed.at)]))
    setRemoved(null)
  }

  const changeType = (set, value, i) => {
    if (value === '__remove') removeSet(set, i)
    else patchSet(set.key, { set_type: value })
  }

  // Empty boxes take the value shown in grey (last time's set), like a quick "same again".
  const toggleDone = (set, i) => {
    if (set.done) {
      patchSet(set.key, { done: false })
      return
    }
    const prev = previous[i] || {}
    const filled = { ...set }
    for (const [field] of columns) {
      if (num(filled[field]) === null && num(prev[field]) !== null) filled[field] = prev[field]
    }
    const needed = ex.tracking === 'weight_reps' || ex.tracking === 'reps' ? ['reps'] : ex.tracking === 'duration' ? ['duration_seconds'] : []
    const missing = needed.some((f) => num(filled[f]) === null) || (ex.tracking === 'distance_time' && num(filled.distance_km) === null && num(filled.duration_seconds) === null)
    if (missing) {
      setShake(set.key)
      setTimeout(() => setShake(null), 500)
      return
    }
    const done = { ...filled, done: true }
    patchSet(set.key, done)
    onSetDone?.(ex, done)
  }

  const copyPrevious = (set, prev) => {
    if (!prev || set.done) return
    const patch = {}
    for (const [field] of columns) patch[field] = prev[field] ?? ''
    patchSet(set.key, patch)
  }

  return (
    <section className={`card exercise-block ${supersetLabel ? 'in-superset' : ''}`}>
      <header className="exercise-head">
        <ExerciseGuideButton ex={ex} />
        <div className="grow">
          <div className="row gap-sm wrap">
            {ex.exercise_id ? (
              <Link to={`/exercises/${ex.exercise_id}`} className="exercise-name">
                {t(ex.name)}
              </Link>
            ) : (
              <strong className="exercise-name">{t(ex.name)}</strong>
            )}
            {supersetLabel && <span className="superset-tag">{t('Superset {x}', { x: supersetLabel })}</span>}
          </div>
          <span className="muted small">
            {ex.muscle_group ? t(label(ex.muscle_group)) : ''}
            {ex.equipment ? ` · ${t(label(ex.equipment))}` : ''}
          </span>
        </div>
        <details className="menu" ref={menu}>
          <summary aria-label={t('Exercise options')}>⋯</summary>
          <div className="menu-list">
            {onReplace && (
              <button type="button" onClick={() => { closeMenu(); onReplace() }}>
                ⇄ {t('Replace exercise')}
              </button>
            )}
            <button type="button" disabled={index === 0} onClick={() => { closeMenu(); onMove(-1) }}>
              ↑ {t('Move up')}
            </button>
            <button type="button" disabled={index === count - 1} onClick={() => { closeMenu(); onMove(1) }}>
              ↓ {t('Move down')}
            </button>
            {onToggleSuperset && (index < count - 1 || ex.superset_group) && (
              <button type="button" onClick={() => { closeMenu(); onToggleSuperset() }}>
                ⛓ {ex.superset_group ? t('Remove from superset') : t('Superset with next')}
              </button>
            )}
            <button type="button" className="danger" onClick={() => { closeMenu(); onRemove() }}>
              ✕ {t('Remove exercise')}
            </button>
          </div>
        </details>
      </header>

      <div className="row gap-sm wrap exercise-tools">
        <input
          className="input input-sm grow"
          value={ex.notes}
          maxLength={500}
          onChange={(e) => onChange((prev) => ({ ...prev, notes: e.target.value }))}
          placeholder={t('Add notes here...')}
          aria-label={t('Notes')}
        />
        <label className="rest-pick">
          <span aria-hidden="true">⏱</span>
          <select className="input input-sm" value={ex.rest_seconds ?? 0} onChange={(e) => onChange((prev) => ({ ...prev, rest_seconds: Number(e.target.value) }))} aria-label={t('Rest timer')}>
            {REST_OPTIONS.map((r) => (
              <option key={r} value={r}>
                {r ? `${t('Rest')} ${clock(r)}` : t('Rest timer off')}
              </option>
            ))}
          </select>
        </label>
        {ex.equipment === 'barbell' && <PlateCalculator sets={ex.sets} />}
      </div>

      {hint && hasOpenSets(ex.sets) && (
        <WeightHint hint={hint} applied={hintApplied(ex.sets, hint)} onApply={() => setSets((sets) => applyHint(sets, hint))} />
      )}

      <div className="set-table" role="table" aria-label={t(ex.name)}>
        <div className={`set-row set-head cols-${columns.length} ${live ? 'live' : ''}`} role="row">
          <span role="columnheader" className="center">{t('SET')}</span>
          {live && <span role="columnheader">{t('PREVIOUS')}</span>}
          {columns.map(([field, heading]) => (
            <span key={field} role="columnheader" className="center">
              {t(heading)}
            </span>
          ))}
          {live && (
            <span role="columnheader" className="center">
              ✓
            </span>
          )}
          <span role="columnheader" aria-label={t('Remove set')} />
        </div>

        {ex.sets.map((set, i) => {
          const prev = previous[i]
          return (
            <div
              key={set.key}
              role="row"
              className={`set-row cols-${columns.length} ${live ? 'live' : ''} ${set.done ? 'done' : ''} ${shake === set.key ? 'shake' : ''} type-${set.set_type}`}
            >
              <span role="cell" className="set-type">
                <span className="set-badge" aria-hidden="true">
                  {badges[i]}
                </span>
                <select value={set.set_type} onChange={(e) => changeType(set, e.target.value, i)} aria-label={t('Set {n} type', { n: i + 1 })}>
                  <option value="warmup">W · {t('Warm-up set')}</option>
                  <option value="normal">{badges[i].match(/\d/) ? badges[i] : '#'} · {t('Normal set')}</option>
                  <option value="drop">D · {t('Drop set')}</option>
                  <option value="failure">F · {t('Failure set')}</option>
                  <option value="__remove">✕ {t('Remove set')}</option>
                </select>
              </span>

              {live && (
                <button type="button" role="cell" className="prev-cell" disabled={!prev || set.done} onClick={() => copyPrevious(set, prev)} title={prev ? t('Use last time\'s values') : ''}>
                  {prev ? setLabel(prev, ex.tracking, t, number) : '—'}
                </button>
              )}

              {columns.map(([field]) =>
                field === 'duration_seconds' ? (
                  <TimeInput
                    key={field}
                    value={set.duration_seconds}
                    placeholder={prev && num(prev.duration_seconds) !== null ? clock(prev.duration_seconds) : '0:00'}
                    disabled={set.done}
                    onChange={(v) => patchSet(set.key, { duration_seconds: v })}
                    label={t('Time')}
                  />
                ) : (
                  <input
                    key={field}
                    role="cell"
                    className="set-input"
                    inputMode={field === 'reps' ? 'numeric' : 'decimal'}
                    value={set[field]}
                    disabled={set.done}
                    placeholder={prev && num(prev[field]) !== null ? String(prev[field]) : field === 'reps' ? '0' : '-'}
                    aria-label={t(field === 'reps' ? 'Reps' : field === 'distance_km' ? 'Distance (km)' : 'Weight (kg)')}
                    onChange={(e) => {
                      const v = e.target.value.replace(',', '.')
                      if (v === '' || (field === 'reps' ? /^\d{0,4}$/ : /^\d{0,4}(\.\d{0,3})?$/).test(v)) patchSet(set.key, { [field]: v })
                    }}
                  />
                ),
              )}

              {live && (
                <span role="cell" className="center">
                  <button
                    type="button"
                    className={`done-btn ${set.done ? 'on' : ''}`}
                    aria-pressed={set.done}
                    aria-label={set.done ? t('Mark set {n} as not done', { n: i + 1 }) : t('Complete set {n}', { n: i + 1 })}
                    onClick={() => toggleDone(set, i)}
                  >
                    ✓
                  </button>
                </span>
              )}
              <span role="cell" className="center">
                <button type="button" className="remove-set" onClick={() => removeSet(set, i)} aria-label={t('Remove set {n}', { n: i + 1 })} title={t('Remove set')}>
                  ✕
                </button>
              </span>
            </div>
          )
        })}
      </div>

      {removed && (
        <div className="set-removed" role="status">
          <span>{t('Set removed.')}</span>
          <button type="button" onClick={undoRemove}>
            {t('Undo')}
          </button>
        </div>
      )}

      <button type="button" className="add-set" onClick={addSet}>
        + {t('Add set')}
      </button>
    </section>
  )
}

/** "Go up to 62.5 kg" and a button that fills it in. */
function WeightHint({ hint, applied, onApply }) {
  const { t, number } = usePrefs()
  const kg = `${number(hint.weight, 2)} ${t('kg')}`
  const text = {
    up: t('You finished every set last time. Go up to {w}.', { w: kg }),
    stay: t('Stay at {w} until you finish every planned rep. Last time: {reps}.', { w: kg, reps: hint.reps.map((r) => number(r)).join(t(', ')) }),
    break: t('It has been over 4 weeks. Start again with {w} or less.', { w: kg }),
  }[hint.type]

  return (
    <div className={`weight-hint ${hint.type}`}>
      <span className="weight-hint-icon" aria-hidden="true">
        {hint.type === 'up' ? '↑' : '='}
      </span>
      <span className="grow">{text}</span>
      {applied ? (
        <span className="weight-hint-set">✓ {t('Weight set')}</span>
      ) : (
        <button type="button" className="btn btn-ghost btn-sm" onClick={onApply}>
          {t('Use {w}', { w: kg })}
        </button>
      )}
    </div>
  )
}

/** mm:ss text box that stores seconds. */
function TimeInput({ value, onChange, placeholder, disabled, label: aria }) {
  const [text, setText] = useState(null)
  const shown = text ?? (num(value) !== null ? clock(value) : '')
  return (
    <input
      role="cell"
      className="set-input"
      inputMode="numeric"
      value={shown}
      disabled={disabled}
      placeholder={placeholder}
      aria-label={aria}
      onFocus={() => setText(shown)}
      onChange={(e) => /^[\d:]{0,8}$/.test(e.target.value) && setText(e.target.value)}
      onBlur={() => {
        onChange(parseClock(text ?? ''))
        setText(null)
      }}
    />
  )
}
