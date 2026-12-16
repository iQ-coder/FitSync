/* Which plates to put on each side of the bar. All weights in kg. */

export const PLATES = [25, 20, 15, 10, 5, 2.5, 1.25]
export const BARS = [20, 15, 10, 7.5]

const UNIT = 1.25 // every plate is a multiple of this

/** Fewest plates for every reachable weight up to `limit` units: last[n] = the plate that got there. */
function table(plates, limit) {
  const count = [0]
  const last = [0]
  for (let n = 1; n <= limit; n++) {
    count[n] = Infinity
    for (const p of plates) {
      const u = Math.round(p / UNIT)
      if (u <= n && count[n - u] + 1 < count[n]) {
        count[n] = count[n - u] + 1
        last[n] = p
      }
    }
  }
  return { count, last }
}

/**
 * @returns { side, total, exact, above } side: plates for one side, heaviest first;
 *   total: weight with the bar (the closest that is not heavier than the target);
 *   above: the next possible total when the target cannot be made, or null.
 *   null when the target is lighter than the bar.
 */
export function platesFor(target, bar, plates = PLATES) {
  const perSide = (target - bar) / 2
  if (!(perSide >= 0)) return null

  const want = Math.floor(perSide / UNIT + 1e-9)
  const limit = want + 21 // enough to find the next step up even with only 25 kg plates
  const { count, last } = table([...plates].sort((a, b) => b - a), limit)

  let n = want
  while (count[n] === Infinity) n -= 1
  const total = bar + n * UNIT * 2
  const exact = Math.abs(total - target) < 0.001

  let above = null
  if (!exact) for (let i = want + 1; i <= limit && above === null; i++) if (count[i] !== Infinity) above = bar + i * UNIT * 2

  const side = []
  for (let i = n; i > 0; i -= Math.round(side[side.length - 1] / UNIT)) side.push(last[i])
  return { side: side.sort((a, b) => b - a), total, exact, above }
}
