import { useState } from 'react'
import { BARS, PLATES, platesFor } from '../lib/plates'
import { usePrefs } from '../lib/prefs'
import { num } from '../lib/workout'
import { Alert, Field, Input, Modal, Select } from './ui'

const KEY = 'fitsync-plates'

/** The bar and plates of the user's gym are remembered on this device. */
function readGear() {
  try {
    const g = JSON.parse(localStorage.getItem(KEY))
    return { bar: BARS.includes(g.bar) ? g.bar : 20, plates: PLATES.filter((p) => g.plates.includes(p)) }
  } catch {
    return { bar: 20, plates: PLATES }
  }
}

/** Button that opens the calculator for one barbell exercise. */
export default function PlateCalculator({ sets }) {
  const { t, number } = usePrefs()
  const [open, setOpen] = useState(false)
  const [gear, setGear] = useState(readGear)
  const [weight, setWeight] = useState('')

  const weights = [...new Set(sets.map((s) => num(s.weight_kg)).filter((w) => w > 0))]
  const kg = (n) => `${number(n, 2)} ${t('kg')}`

  const show = () => {
    const next = sets.find((s) => !s.done && num(s.weight_kg)) || sets.find((s) => num(s.weight_kg))
    setWeight(String(num(next?.weight_kg) ?? ''))
    setGear(readGear())
    setOpen(true)
  }
  const change = (patch) => {
    const next = { ...gear, ...patch }
    setGear(next)
    localStorage.setItem(KEY, JSON.stringify(next))
  }

  const target = num(weight)
  const result = target === null ? null : platesFor(target, gear.bar, gear.plates)
  const grouped = result ? PLATES.map((p) => [p, result.side.filter((x) => x === p).length]).filter(([, n]) => n) : []

  return (
    <>
      <button type="button" className="chip-btn" onClick={show}>
        {t('Plates')}
      </button>
      <Modal open={open} title={t('Plate calculator')} onClose={() => setOpen(false)}>
        <div className="stack">
          {weights.length > 1 && (
            <div className="chip-row" role="group" aria-label={t('Weights in this exercise')}>
              {weights.map((w) => (
                <button key={w} type="button" className={`chip ${target === w ? 'active' : ''}`} aria-pressed={target === w} onClick={() => setWeight(String(w))}>
                  {kg(w)}
                </button>
              ))}
            </div>
          )}
          <div className="grid grid-2">
            <Field label={t('Total weight (kg)')}>
              <Input
                inputMode="decimal"
                value={weight}
                onChange={(e) => {
                  const v = e.target.value.replace(',', '.')
                  if (/^\d{0,3}(\.\d{0,2})?$/.test(v)) setWeight(v)
                }}
              />
            </Field>
            <Field label={t('Bar')}>
              <Select value={gear.bar} onChange={(e) => change({ bar: Number(e.target.value) })}>
                {BARS.map((b) => (
                  <option key={b} value={b}>
                    {kg(b)}
                  </option>
                ))}
              </Select>
            </Field>
          </div>

          {target !== null && !result && <Alert tone="warning">{t('This is lighter than the bar ({w}).', { w: kg(gear.bar) })}</Alert>}
          {result && (
            <>
              <div className="bar-picture" dir="ltr" aria-hidden="true">
                <span className="bar-shaft" />
                <span className="bar-collar" />
                {result.side.map((p, i) => (
                  <span key={i} className="bar-plate" data-kg={p}>
                    {p}
                  </span>
                ))}
                <span className="bar-end" />
              </div>
              <p className="m0" role="status">
                {grouped.length ? (
                  <>
                    <span className="muted">{t('On each side')}: </span>
                    <strong>{grouped.map(([p, n]) => `${number(n)} × ${number(p, 2)}`).join(' + ')}</strong>
                  </>
                ) : (
                  <strong>{t('Just the bar')}</strong>
                )}
              </p>
              {!result.exact && (
                <Alert tone="info">
                  {result.above
                    ? t('{w} cannot be made with these plates. This is {low}; the next one up is {high}.', { w: kg(target), low: kg(result.total), high: kg(result.above) })
                    : t('{w} cannot be made with these plates. This is {low}.', { w: kg(target), low: kg(result.total) })}
                </Alert>
              )}
            </>
          )}

          <div>
            <small className="muted">{t('Plates in your gym')}</small>
            <div className="chip-row" role="group" aria-label={t('Plates in your gym')}>
              {PLATES.map((p) => {
                const on = gear.plates.includes(p)
                return (
                  <button
                    key={p}
                    type="button"
                    className={`chip ${on ? 'active' : ''}`}
                    aria-pressed={on}
                    onClick={() => change({ plates: PLATES.filter((x) => (x === p ? !on : gear.plates.includes(x))) })}
                  >
                    {number(p, 2)}
                  </button>
                )
              })}
            </div>
          </div>
        </div>
      </Modal>
    </>
  )
}
