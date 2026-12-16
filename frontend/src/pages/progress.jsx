import { useState, useMemo, useEffect } from 'react'
import api, { errorMessage } from '../services/api'
import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'

// Uses the shared client (Bearer token, offline cache).
async function apiRequest(path, options = {}) {
  try {
    const res = await api.request({
      url: path,
      method: options.method || 'GET',
      data: typeof options.body === 'string' ? JSON.parse(options.body) : options.body,
    })
    return res.data
  } catch (error) {
    throw new Error(errorMessage(error))
  }
}

const pad = (n) => String(n).padStart(2, '0')

function getToday() {
  const d = new Date()
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

function parseISO(iso) {
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(y, m - 1, d)
}

function daysAgo(iso) {
  return Math.floor((new Date() - parseISO(iso)) / 86400000)
}

const byDate = (a, b) => a.date.localeCompare(b.date)

// const initialWeights = [
//   { date: '2026-08-22', weight: 82.0 },
//   { date: '2026-09-01', weight: 81.2 },
//   { date: '2026-09-12', weight: 80.1 },
//   { date: '2026-09-24', weight: 79.4 },
//   { date: '2026-10-05', weight: 78.6 },
//   { date: '2026-10-16', weight: 77.9 },
//   { date: '2026-10-27', weight: 77.2 },
//   { date: '2026-11-07', weight: 76.8 },
//   { date: '2026-11-17', weight: 76.4 },
// ]

const metrics = [
  { key: 'chest', label: 'Chest', good: 'up' },
  { key: 'waist', label: 'Waist', good: 'down' },
  { key: 'hips', label: 'Hips', good: 'down' },
  { key: 'arm', label: 'Arm', good: 'up' },
  { key: 'thigh', label: 'Thigh', good: 'up' },
]

// const initialMeasurements = [
//   { date: '2026-08-22', chest: 100, waist: 92, hips: 100, arm: 33, thigh: 58 },
//   { date: '2026-11-17', chest: 101, waist: 86, hips: 97, arm: 34.5, thigh: 57.5 },
// ]

// const initialPhotos = [
//   { id: 1, date: '2026-08-22', label: 'Start', url: null },
//   { id: 2, date: '2026-10-05', label: 'Week 6', url: null },
//   { id: 3, date: '2026-11-17', label: 'Latest', url: null },
// ]

const emptyMeasure = { date: null, chest: 0, waist: 0, hips: 0, arm: 0, thigh: 0 }
const emptyMeasureForm = { chest: '', waist: '', hips: '', arm: '', thigh: '' }

function WeightChart({ entries, goal }) {
  const { t, number, shortDate } = usePrefs()
  const W = 600
  const H = 240
  const padL = 44
  const padR = 16
  const padT = 16
  const padB = 28

  if (entries.length < 2) {
    return <p className="pg-empty">{t('Add at least two entries to see the chart.')}</p>
  }

  const values = entries.map((e) => Number(e.weight))
  const all = goal > 0 ? [...values, Number(goal)] : values
  const min = Math.floor(Math.min(...all) - 1)
  const max = Math.ceil(Math.max(...all) + 1)

  const x = (i) => padL + (i / (entries.length - 1)) * (W - padL - padR)
  const y = (v) => padT + (1 - (v - min) / (max - min)) * (H - padT - padB)

  const line = entries.map((e, i) => `${x(i)},${y(Number(e.weight))}`).join(' ')
  const area = `${x(0)},${H - padB} ${line} ${x(entries.length - 1)},${H - padB}`
  const ticks = Array.from({ length: 5 }, (_, i) => min + ((max - min) * i) / 4)
  const labelIdx = [...new Set([0, Math.floor((entries.length - 1) / 2), entries.length - 1])]

  return (
    <svg viewBox={`0 0 ${W} ${H}`} width="100%" role="img" aria-label={t('Weight chart')} style={{ direction: 'ltr' }}>
      {ticks.map((tick, i) => (
        <g key={`tick-${i}-${tick.toFixed(2)}`}>
          <line x1={padL} x2={W - padR} y1={y(tick)} y2={y(tick)} stroke="var(--border)" strokeWidth="1" />
          <text x={padL - 8} y={y(tick) + 4} textAnchor="end" fontSize="11" fill="#8b8b95">
            {number(tick)}
          </text>
        </g>
      ))}

      {goal > 0 && (
        <g>
          <line
            x1={padL}
            x2={W - padR}
            y1={y(Number(goal))}
            y2={y(Number(goal))}
            stroke="#22c55e"
            strokeWidth="1.5"
            strokeDasharray="6 5"
          />
          <text x={W - padR} y={y(Number(goal)) - 6} textAnchor="end" fontSize="11" fill="#22c55e">
            {t('Goal {n} kg', { n: number(goal, 1) })}
          </text>
        </g>
      )}

      <polygon points={area} fill="#e11d2e" opacity="0.12" />
      <polyline
        points={line}
        fill="none"
        stroke="#e11d2e"
        strokeWidth="3"
        strokeLinejoin="round"
        strokeLinecap="round"
      />

      {entries.map((e, i) => (
        <circle
          key={`pt-${i}-${e.date}`}
          cx={x(i)}
          cy={y(Number(e.weight))}
          r="4"
          fill="#17171c"
          stroke="#e11d2e"
          strokeWidth="2.5"
        />
      ))}

      {labelIdx.map((i, idx) => (
        <text
          key={`lbl-${idx}-${i}-${entries[i]?.date}`}
          x={x(i)}
          y={H - 8}
          textAnchor={i === 0 ? 'start' : i === entries.length - 1 ? 'end' : 'middle'}
          fontSize="11"
          fill="#8b8b95"
        >
          {shortDate(entries[i].date)}
        </text>
      ))}
    </svg>
  )
}

export default function Progress() {
  const { t, number, shortDate, lang } = usePrefs()
  const [weights, setWeights] = useState([]) // useState(initialWeights)
  const [goal, setGoal] = useState(0) // useState(72)
  const [goalInput, setGoalInput] = useState('') // useState('72')
  const [range, setRange] = useState('all')
  const [newWeight, setNewWeight] = useState('')
  const [newDate, setNewDate] = useState(getToday())
  const [measurements, setMeasurements] = useState([]) // useState(initialMeasurements)
  const [measureForm, setMeasureForm] = useState(emptyMeasureForm)
  const [photos, setPhotos] = useState([]) // useState(initialPhotos)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true

    async function loadProgress() {
      setLoading(true)
      setError('')
      try {
        const res = await apiRequest('/progress')
        if (!active) return

        const normalizedWeights = (res.weights || []).map((w) => ({
          ...w,
          date: String(w.date).slice(0, 10),
          weight: Number(w.weight),
        }))
        const normalizedMeasurements = (res.measurements || []).map((m) => ({
          ...m,
          date: String(m.date).slice(0, 10),
          chest: Number(m.chest ?? 0),
          waist: Number(m.waist ?? 0),
          hips: Number(m.hips ?? 0),
          arm: Number(m.arm ?? 0),
          thigh: Number(m.thigh ?? 0),
        }))

        setWeights(normalizedWeights)
        const g = res.goal !== null && res.goal !== undefined ? Number(res.goal) : 0
        setGoal(g)
        setGoalInput(g > 0 ? String(g) : '')
        setMeasurements(normalizedMeasurements)
        setPhotos(res.photos || [])
      } catch (err) {
        if (active) setError(err.message || 'Failed to load progress data.')
      } finally {
        if (active) setLoading(false)
      }
    }

    loadProgress()
    return () => {
      active = false
    }
  }, [])

  const sorted = useMemo(() => [...weights].sort(byDate), [weights])

  const chartEntries = useMemo(
    () => (range === 'all' ? sorted : sorted.filter((e) => daysAgo(e.date) <= range)),
    [sorted, range]
  )

  const start = sorted[0]?.weight ?? 0
  const current = sorted[sorted.length - 1]?.weight ?? 0
  const change = current - start
  const toGo = current - goal
  const wantsLoss = goal > 0 ? goal <= start : true
  const changeIsGood = wantsLoss ? change <= 0 : change >= 0
  const percent =
    !goal || start === goal
      ? 0
      : Math.max(0, Math.min(100, ((start - current) / (start - goal)) * 100))

  const sortedMeasurements = useMemo(() => [...measurements].sort(byDate), [measurements])
  const firstM = sortedMeasurements[0] ?? emptyMeasure
  const lastM = sortedMeasurements[sortedMeasurements.length - 1] ?? emptyMeasure
  const waistChange = Number(lastM.waist ?? 0) - Number(firstM.waist ?? 0)

  async function handleAddWeight(event) {
    event.preventDefault()
    const w = Number(newWeight)
    if (!w || w <= 0 || !newDate) return

    setError('')
    try {
      const res = await apiRequest('/progress/weights', {
        method: 'POST',
        body: JSON.stringify({
          date: newDate,
          weight: Number(w.toFixed(1)),
        }),
      })
      const saved = {
        ...res.data,
        date: String(res.data?.date || newDate).slice(0, 10),
        weight: Number(res.data?.weight ?? w.toFixed(1)),
      }
      setWeights((cur) => [...cur.filter((x) => x.date !== saved.date), saved].sort(byDate))
      setNewWeight('')
    } catch (err) {
      setError(err.message || 'Failed to save weight.')
    }
  }

  async function handleDeleteWeight(date) {
    setError('')
    try {
      await apiRequest(`/progress/weights/${date}`, { method: 'DELETE' })
      setWeights((cur) => cur.filter((x) => x.date !== date))
    } catch (err) {
      setError(err.message || 'Failed to delete weight.')
    }
  }

  async function handleSaveGoal(event) {
    event.preventDefault()
    const g = Number(goalInput)
    if (!(g > 0)) return

    setError('')
    try {
      const res = await apiRequest('/progress/goal', {
        method: 'PUT',
        body: JSON.stringify({ goal_weight: g }),
      })
      const savedGoal = Number(res.goal ?? g)
      setGoal(savedGoal)
      setGoalInput(String(savedGoal))
    } catch (err) {
      setError(err.message || 'Failed to save goal.')
    }
  }

  async function handleAddMeasurement(event) {
    event.preventDefault()

    const payload = { date: getToday() }
    let any = false

    metrics.forEach((m) => {
      const raw = measureForm[m.key]
      if (raw !== '' && raw !== null && raw !== undefined) {
        const v = Number(raw)
        if (v > 0) {
          payload[m.key] = v
          any = true
        }
      }
    })

    if (!any) return

    setError('')
    try {
      const res = await apiRequest('/progress/measurements', {
        method: 'POST',
        body: JSON.stringify(payload),
      })
      const saved = {
        ...res.data,
        date: String(res.data?.date || payload.date).slice(0, 10),
        chest: Number(res.data?.chest ?? 0),
        waist: Number(res.data?.waist ?? 0),
        hips: Number(res.data?.hips ?? 0),
        arm: Number(res.data?.arm ?? 0),
        thigh: Number(res.data?.thigh ?? 0),
      }
      setMeasurements((cur) => [...cur.filter((x) => x.date !== saved.date), saved].sort(byDate))
      setMeasureForm(emptyMeasureForm)
    } catch (err) {
      setError(err.message || 'Failed to save measurements.')
    }
  }

  async function handlePhoto(event) {
    const file = event.target.files?.[0]
    if (!file) return

    setError('')
    try {
      const formData = new FormData()
      formData.append('image', file)
      formData.append('date', getToday())

      const res = await apiRequest('/progress/photos', {
        method: 'POST',
        body: formData,
      })
      if (res.data) {
        setPhotos((cur) => [...cur, res.data])
      }
    } catch (err) {
      setError(err.message || 'Failed to upload photo.')
    } finally {
      event.target.value = ''
    }
  }

  async function handleDeletePhoto(photo) {
    setError('')
    try {
      await apiRequest(`/progress/photos/${photo.id}`, { method: 'DELETE' })
      setPhotos((cur) => cur.filter((p) => p.id !== photo.id))
    } catch (err) {
      setError(err.message || 'Failed to delete photo.')
    }
  }

  const toneClass = (good, diff) => (diff === 0 ? 'pg-neutral' : good ? 'pg-good' : 'pg-bad')
  // Intl adds the marks that keep the sign on the correct side in Arabic.
  const sign = (n) =>
    new Intl.NumberFormat(lang === 'ar' ? 'ar-SY' : 'en-GB', {
      signDisplay: 'exceptZero',
      minimumFractionDigits: 1,
      maximumFractionDigits: 1,
    }).format(n)
  const kg = (n) => `${number(n, 1)} ${t('kg')}`
  const cm = (n) => `${number(n, 1)} ${t('cm')}`
  // Photos without a caption are stored as "Photo 3".
  const photoLabel = (text) => {
    const auto = /^Photo (\d+)$/.exec(text || '')
    return auto ? t('Photo {n}', { n: number(auto[1]) }) : text || ''
  }

  return (
    <div className="progress-page">
      <style>{css}</style>
        <header className="page-header">
          <div>
            <span className="eyebrow">{t('YOUR TRANSFORMATION JOURNEY')}</span>
            <h1>{t('Progress')}</h1>
            <p>{t('Monitor your weight, body measurements, and progress photos over time.')}</p>
          </div>
          <Link to="/summary" className="link-btn">{t('Weekly summary')} ›</Link>
        </header>

        {error && <div className="pg-error">{t(error)}</div>}
        {loading && <p className="pg-empty" style={{ marginBottom: 20 }}>{t('Loading...')}</p>}

        {/* Summary */}
        <section className="pg-stats">
          <div className="pg-card">
            <div className="pg-label">{t('Current weight')}</div>
            <div className="pg-value">
              {number(current, 1)} <small>{t('kg')}</small>
            </div>
            <div className={toneClass(changeIsGood, change)}>
              {t('{n} since start', { n: `${sign(change)} ${t('kg')}` })}
            </div>
          </div>

          <div className="pg-card">
            <div className="pg-label">{t('Goal weight')}</div>
            <div className="pg-value">
              {number(goal, 1)} <small>{t('kg')}</small>
            </div>
            <div className="pg-neutral">{t('{n} to go', { n: kg(Math.abs(toGo)) })}</div>
          </div>

          <div className="pg-card">
            <div className="pg-label">{t('Goal progress')}</div>
            <div className="pg-value">{number(percent)}%</div>
            <div className="pg-bar">
              <div className="pg-bar-fill" style={{ width: `${percent}%` }} />
            </div>
          </div>

          <div className="pg-card">
            <div className="pg-label">{t('Waist')}</div>
            <div className="pg-value">
              {number(lastM.waist, 1)} <small>{t('cm')}</small>
            </div>
            <div className={toneClass(waistChange <= 0, waistChange)}>
              {t('{n} since start', { n: `${sign(waistChange)} ${t('cm')}` })}
            </div>
          </div>
        </section>

        {/* Weight */}
        <section className="pg-section">
          <div className="pg-heading">
            <h2>{t('Weight Tracking')}</h2>

            <div className="pg-tabs">
              {[
                { label: '30 days', value: 30 },
                { label: '90 days', value: 90 },
                { label: 'All', value: 'all' },
              ].map((tab) => (
                <button
                  key={tab.label}
                  type="button"
                  className={range === tab.value ? 'active' : ''}
                  onClick={() => setRange(tab.value)}
                >
                  {t(tab.label)}
                </button>
              ))}
            </div>
          </div>

          <div className="pg-two">
            <div className="pg-card">
              <WeightChart entries={chartEntries} goal={goal} />
            </div>

            <div className="pg-card">
              <form className="pg-form" onSubmit={handleAddWeight}>
                <label>
                  {t('Date')}
                  <input
                    type="date"
                    value={newDate}
                    max={getToday()}
                    onChange={(e) => setNewDate(e.target.value)}
                  />
                </label>
                <label>
                  {t('Weight (kg)')}
                  <input
                    type="number"
                    step="0.1"
                    min="0"
                    value={newWeight}
                    onChange={(e) => setNewWeight(e.target.value)}
                    placeholder={t('e.g. 76.0')}
                  />
                </label>
                <button type="submit" className="pg-btn">{t('Add')}</button>
              </form>

              <form className="pg-form pg-goal-form" onSubmit={handleSaveGoal}>
                <label>
                  {t('Goal (kg)')}
                  <input
                    type="number"
                    step="0.1"
                    min="0"
                    value={goalInput}
                    onChange={(e) => setGoalInput(e.target.value)}
                  />
                </label>
                <button type="submit" className="pg-btn pg-btn-ghost">{t('Save goal')}</button>
              </form>

              <div className="pg-log">
                {[...sorted].reverse().map((entry, idx, arr) => {
                  const prev = arr[idx + 1]
                  const diff = prev ? entry.weight - prev.weight : null

                  return (
                    <div className="pg-log-row" key={entry.date}>
                      <span className="pg-log-date">{shortDate(entry.date)}</span>
                      <strong>{kg(entry.weight)}</strong>
                      <span
                        className={
                          diff === null ? 'pg-neutral' : toneClass(wantsLoss ? diff <= 0 : diff >= 0, diff)
                        }
                      >
                        {diff === null ? '—' : sign(diff)}
                      </span>
                      <button
                        type="button"
                        className="pg-del"
                        onClick={() => handleDeleteWeight(entry.date)}
                        aria-label={t('Delete entry')}
                      >
                        ×
                      </button>
                    </div>
                  )
                })}
              </div>
            </div>
          </div>
        </section>

        {/* Measurements */}
        <section className="pg-section">
          <div className="pg-heading">
            <h2>{t('Body Measurements')}</h2>
            <span>{t('Last updated {date}', { date: shortDate(lastM.date) })}</span>
          </div>

          <div className="pg-two">
            <div className="pg-card">
              <table className="pg-table">
                <thead>
                  <tr>
                    <th>{t('Measurement')}</th>
                    <th>{t('Start')}</th>
                    <th>{t('Current')}</th>
                    <th>{t('Change')}</th>
                  </tr>
                </thead>
                <tbody>
                  {metrics.map((m) => {
                    const diff = Number(lastM[m.key] ?? 0) - Number(firstM[m.key] ?? 0)
                    const good = m.good === 'down' ? diff <= 0 : diff >= 0

                    return (
                      <tr key={m.key}>
                        <td>{t(m.label)}</td>
                        <td>{cm(firstM[m.key])}</td>
                        <td><strong>{cm(lastM[m.key])}</strong></td>
                        <td className={toneClass(good, diff)}>{sign(diff)} {t('cm')}</td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="pg-card">
              <form className="pg-form pg-measure-form" onSubmit={handleAddMeasurement}>
                {metrics.map((m) => (
                  <label key={m.key}>
                    {t(m.label)} ({t('cm')})
                    <input
                      type="number"
                      step="0.1"
                      min="0"
                      value={measureForm[m.key]}
                      placeholder={String(lastM[m.key])}
                      onChange={(e) =>
                        setMeasureForm((cur) => ({ ...cur, [m.key]: e.target.value }))
                      }
                    />
                  </label>
                ))}
                <button type="submit" className="pg-btn">{t('Save measurements')}</button>
              </form>
            </div>
          </div>
        </section>

        {/* Photos */}
        <section className="pg-section">
          <div className="pg-heading">
            <h2>{t('Progress Photos')}</h2>

            <label className="pg-btn pg-upload">
              + {t('Add photo')}
              <input type="file" accept="image/*" onChange={handlePhoto} hidden />
            </label>
          </div>

          <div className="pg-photos">
            {[...photos].sort(byDate).map((photo) => (
              <div className="pg-photo" key={photo.id}>
                <div className="pg-photo-frame">
                  {photo.url ? (
                    <img src={photo.url} alt={photoLabel(photo.label)} />
                  ) : (
                    <div className="pg-photo-empty">📷</div>
                  )}

                  <button
                    type="button"
                    className="pg-del pg-photo-del"
                    onClick={() => handleDeletePhoto(photo)}
                    aria-label={t('Delete photo')}
                  >
                    ×
                  </button>
                </div>

                <div className="pg-photo-meta">
                  <strong>{photoLabel(photo.label)}</strong>
                  <span>{shortDate(photo.date)}</span>
                </div>
              </div>
            ))}
          </div>
        </section>
    </div>
  )
}

const css = `
.pg-card { background:var(--bg-card); border:1px solid var(--border); border-radius:16px; padding:22px; }
.pg-stats { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:16px; margin-bottom:32px; }
.pg-label { font-size:12px; letter-spacing:.12em; text-transform:uppercase; color:var(--text-secondary); font-weight:700; }
.pg-value { font-size:34px; font-weight:800; color:var(--text-primary); margin:8px 0 6px; }
.pg-value small { font-size:15px; font-weight:500; color:var(--text-secondary); }
.pg-good { color:var(--success); }
.pg-bad { color:var(--danger); }
.pg-neutral { color:var(--text-secondary); }
.pg-bar { height:8px; background:var(--border); border-radius:999px; overflow:hidden; margin-top:14px; }
.pg-bar-fill { height:100%; background:var(--primary); border-radius:999px; transition:width .3s; }
.pg-section { margin-bottom:36px; }
.pg-heading { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
.pg-heading h2 { margin:0; font-size:22px; color:var(--text-primary); }
.pg-heading > span { color:var(--text-secondary); font-size:14px; }
.pg-two { display:grid; grid-template-columns:3fr 2fr; gap:16px; }
@media (max-width: 1100px) { .pg-two { grid-template-columns:1fr; } }
.pg-tabs { display:flex; gap:6px; }
.pg-tabs button { background:var(--bg-card); color:var(--text-secondary); border:1px solid var(--border); border-radius:10px; padding:8px 14px; cursor:pointer; font-weight:600; }
.pg-tabs button.active { background:var(--primary-soft); color:var(--primary-text); border-color:var(--primary-border); }
.pg-form { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; }
.pg-form label { display:flex; flex-direction:column; gap:6px; font-size:13px; color:var(--text-secondary); font-weight:600; }
.pg-form input { background:var(--bg-input); border:1px solid var(--border); border-radius:10px; padding:10px 12px; color:var(--text-primary); font-size:14px; width:130px; }
.pg-form input:focus { outline:none; border-color:var(--primary); }
.pg-goal-form { margin-top:14px; padding-bottom:16px; border-bottom:1px solid var(--border); }
.pg-measure-form input { width:110px; }
.pg-btn { background:var(--primary); color:var(--text-primary); border:none; border-radius:10px; padding:11px 18px; font-weight:700; cursor:pointer; font-size:14px; }
.pg-btn:hover { background:var(--primary-hover); }
.pg-btn-ghost { background:var(--primary-soft); color:var(--primary-text); border:1px solid var(--primary-border); }
.pg-btn-ghost:hover { background:var(--primary-soft-2); }
.pg-upload { display:inline-block; }
.pg-log { margin-top:12px; max-height:230px; overflow-y:auto; }
.pg-log-row { display:grid; grid-template-columns:1fr 1fr 60px 28px; align-items:center; gap:8px; padding:10px 0; border-bottom:1px solid var(--border); color:var(--text-primary); font-size:14px; }
.pg-log-date { color:var(--text-secondary); }
.pg-del { background:transparent; color:var(--text-secondary); border:none; font-size:20px; cursor:pointer; line-height:1; }
.pg-del:hover { color:var(--danger); }
.pg-empty { color:var(--text-secondary); margin:0; }
.pg-table { width:100%; border-collapse:collapse; color:var(--text-primary); }
.pg-table th { text-align:start; font-size:12px; letter-spacing:.1em; text-transform:uppercase; color:var(--text-secondary); padding:0 0 12px; }
.pg-table td { padding:14px 0; border-top:1px solid var(--border); }
.pg-photos { display:grid; grid-template-columns:repeat(auto-fill, minmax(180px, 1fr)); gap:16px; }
.pg-photo { background:var(--bg-card); border:1px solid var(--border); border-radius:16px; overflow:hidden; }
.pg-photo-frame { position:relative; aspect-ratio:3 / 4; background:var(--bg-input); }
.pg-photo-frame img { width:100%; height:100%; object-fit:cover; display:block; }
.pg-photo-empty { width:100%; height:100%; display:flex; align-items:center; justify-content:center; font-size:42px; background:linear-gradient(160deg, var(--bg-raised), var(--bg-input)); }
.pg-photo-del { position:absolute; top:8px; inset-inline-end:8px; background:rgba(0,0,0,.6); border-radius:8px; width:28px; height:28px; color:var(--text-primary); }
.pg-photo-meta { display:flex; justify-content:space-between; padding:12px 14px; color:var(--text-primary); font-size:14px; }
.pg-photo-meta span { color:var(--text-secondary); }
.pg-error { background:var(--primary-soft); border:1px solid var(--primary-border); color:var(--primary-text); padding:12px 16px; border-radius:12px; margin-bottom:20px; font-size:14px; }
`