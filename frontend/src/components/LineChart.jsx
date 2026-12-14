import { useState } from 'react'

/**
 * Single-series line chart: 2px line, 8px markers, recessive guides,
 * a dashed reference line (e.g. goal) and a hover tooltip per point.
 * data: [{ label, value, tooltip? }]
 */
export default function LineChart({ data, height = 180, reference, referenceLabel, format = (v) => v, ariaLabel }) {
  const [hover, setHover] = useState(null)
  if (!data.length) return null

  const values = data.map((d) => Number(d.value))
  const all = reference != null ? [...values, Number(reference)] : values
  let min = Math.min(...all)
  let max = Math.max(...all)
  if (min === max) {
    min -= 1
    max += 1
  }
  const pad = (max - min) * 0.12
  min -= pad
  max += pad

  const W = 600
  const H = height
  const x = (i) => (data.length === 1 ? W / 2 : 16 + (i * (W - 32)) / (data.length - 1))
  const y = (v) => H - 10 - ((v - min) / (max - min)) * (H - 20)
  const path = data.map((d, i) => `${i ? 'L' : 'M'}${x(i)},${y(Number(d.value))}`).join(' ')

  return (
    <div className="chart" style={{ height: H + 28 }}>
      <svg width="100%" height={H} viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" role="img" aria-label={ariaLabel}>
        <line x1="0" x2={W} y1={H - 0.5} y2={H - 0.5} className="chart-axis" vectorEffect="non-scaling-stroke" />
        {reference != null && (
          <line x1="0" x2={W} y1={y(Number(reference))} y2={y(Number(reference))} className="chart-ref" vectorEffect="non-scaling-stroke" />
        )}
        <path d={path} className="chart-line" vectorEffect="non-scaling-stroke" />
        {hover !== null && <line x1={x(hover)} x2={x(hover)} y1="0" y2={H} className="chart-cross" vectorEffect="non-scaling-stroke" />}
        {data.map((d, i) => (
          <g key={i} onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
            <rect x={x(i) - W / data.length / 2} y="0" width={W / data.length} height={H} fill="transparent" />
          </g>
        ))}
      </svg>
      {/* Markers are HTML so they stay round when the SVG stretches. */}
      {data.map((d, i) => (
        <span
          key={i}
          className={`chart-dot ${hover === i ? 'is-hover' : ''}`}
          style={{ left: `${(x(i) / W) * 100}%`, top: `${y(Number(d.value))}px` }}
        />
      ))}
      <div className="chart-labels">
        <span>{data[0].label}</span>
        {reference != null && referenceLabel && <span className="muted">— — {referenceLabel}</span>}
        <span>{data[data.length - 1].label}</span>
      </div>
      {hover !== null && (
        <div className="chart-tip" style={{ left: `${(x(hover) / W) * 100}%` }}>
          <strong>{format(data[hover].value)}</strong>
          <span>{data[hover].tooltip || data[hover].label}</span>
        </div>
      )}
      <table className="sr-only">
        <tbody>
          {data.map((d, i) => (
            <tr key={i}>
              <th>{d.tooltip || d.label}</th>
              <td>{format(d.value)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
