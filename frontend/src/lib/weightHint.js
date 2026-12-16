/*
 * Which weight to use next, from last time's working sets:
 * - every planned rep done -> go up by the smallest sensible step
 * - some reps missed       -> stay at the same weight
 * - more than four weeks ago -> start again from the last weight
 * Without planned reps (an empty workout), 12 reps on every set means "go up".
 */

const DEFAULT_REPS = 12
const BREAK_DAYS = 28

const isWorking = (s) => s.set_type !== 'warmup' && s.set_type !== 'drop'
const round = (n) => Math.round(n * 100) / 100

/** Kilograms to add: small for dumbbells (per hand), bigger for heavy leg lifts. */
export function weightStep(ex, weight) {
  if (ex.equipment === 'dumbbell') return weight < 10 ? 1 : 2
  if (ex.muscle_group === 'legs' && weight >= 50) return 5
  return 2.5
}

/** Planned reps per working set, e.g. [8, 8, 8], or null when none were planned. */
export function plannedReps(sets) {
  const reps = sets.filter(isWorking).map((s) => Number(s.reps) || 0)
  return reps.length && reps.every((r) => r > 0) ? reps : null
}

/**
 * @returns null, or { type: 'up' | 'stay' | 'break', weight, step, weights, reps }
 *   weight: heaviest suggested weight; weights: one per working set; reps: last time's reps
 */
export function weightHint(ex, previous, lastDate, today) {
  if (!['weight_reps', 'reps'].includes(ex.tracking) || ex.trainer_weight) return null

  const last = previous.filter(isWorking).map((s) => ({ kg: Number(s.weight_kg) || 0, reps: Number(s.reps) || 0 }))
  if (!last.length || last.some((s) => s.kg <= 0)) return null

  const top = Math.max(...last.map((s) => s.kg))
  const result = (type, step = 0) => ({
    type,
    step,
    weight: round(top + step),
    weights: last.map((s) => round(s.kg + step)),
    reps: last.map((s) => s.reps),
  })

  if (lastDate && (new Date(today) - new Date(lastDate)) / 86400000 > BREAK_DAYS) return result('break')

  const planned = ex.target_reps
  const complete = planned
    ? last.length >= planned.length && last.every((s, i) => s.reps >= planned[Math.min(i, planned.length - 1)])
    : last.every((s) => s.reps >= DEFAULT_REPS)
  if (complete) return result('up', weightStep(ex, top))
  return planned ? result('stay') : null
}

/** Puts the suggested weights in the working sets that are not ticked yet. */
export function applyHint(sets, hint) {
  let n = -1
  return sets.map((s) => {
    if (!isWorking(s)) return s
    n += 1
    return s.done ? s : { ...s, weight_kg: hint.weights[Math.min(n, hint.weights.length - 1)] }
  })
}

export function hintApplied(sets, hint) {
  return applyHint(sets, hint).every((s, i) => Number(s.weight_kg) === Number(sets[i].weight_kg))
}

export const hasOpenSets = (sets) => sets.some((s) => isWorking(s) && !s.done)
