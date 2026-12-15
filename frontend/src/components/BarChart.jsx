import { useState } from 'react'

/**
 * Single-series bar chart (no legend needed). Thin bars with rounded data
 * ends anchored to the baseline, a recessive baseline, selective x labels
 * and a hover tooltip per bar. A visually hidden table keeps the values
 * available to screen readers.
 *
 * data: [{ label, value, tooltip? }]
 */
export default function BarChart({ data, height = 160, max, format = (v) => v, ariaLabel, everyNthLabel }) {
  const [hover, setHover] = useState(null)
  const top = Math.max(max ?? 0, ...data.map((d) => Number(d.value) || 0), 1)
  const n = data.length || 1
  const nth = everyNthLabel || Math.ceil(n / 8)

  return (
    <div className="chart" style={{ height: height + 28 }}>
      <svg width="100%" height={height} viewBox={`0 0 ${n * 10} ${height}`} preserveAspectRatio="none" role="img" aria-label={ariaLabel}>
        <line x1="0" x2={n * 10} y1={height - 0.5} y2={height - 0.5} className="chart-axis" vectorEffect="non-scaling-stroke" />
        {data.map((d, i) => {
          const h = ((Number(d.value) || 0) / top) * (height - 6)
          return (
            <g key={i} onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
              {/* Hit target is the whole column, larger than the mark. */}
              <rect x={i * 10} y="0" width="10" height={height} fill="transparent" />
              {h > 0 && (
                <path
                  className={`chart-bar ${hover === i ? 'is-hover' : ''}`}
                  d={roundedTop(i * 10 + 2, height - h, 6, h, Math.min(2, h))}
                />
              )}
            </g>
          )
        })}
      </svg>
      <div className="chart-labels">
        {data.map((d, i) => (
          <span key={i} style={{ width: `${100 / n}%`, justifyContent: i === n - 1 ? 'flex-end' : i === 0 ? 'flex-start' : undefined }}>
            {(n - 1 - i) % nth === 0 ? d.label : ''}
          </span>
        ))}
      </div>
      {hover !== null && data[hover] && (
        <div className="chart-tip" style={{ left: `${((hover + 0.5) / n) * 100}%` }}>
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

function roundedTop(x, y, w, h, r) {
  return `M${x},${y + h} L${x},${y + r} Q${x},${y} ${x + r},${y} L${x + w - r},${y} Q${x + w},${y} ${x + w},${y + r} L${x + w},${y + h} Z`
}
