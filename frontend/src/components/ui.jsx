import { useEffect, useState } from 'react'
import { useT } from '../lib/prefs'

export function Page({ eyebrow, title, subtitle, actions, children }) {
  return (
    <div className="page">
      <header className="page-header">
        <div>
          {eyebrow && <span className="eyebrow">{eyebrow}</span>}
          <h1>{title}</h1>
          {subtitle && <p>{subtitle}</p>}
        </div>
        {actions && <div className="page-actions">{actions}</div>}
      </header>
      {children}
    </div>
  )
}

export function Card({ title, subtitle, action, children, className = '', ...rest }) {
  return (
    <section className={`card ${className}`} {...rest}>
      {(title || action) && (
        <div className="card-head">
          <div>
            {title && <h3>{title}</h3>}
            {subtitle && <p className="muted small">{subtitle}</p>}
          </div>
          {action}
        </div>
      )}
      {children}
    </section>
  )
}

export function Button({ variant = 'primary', size, busy, children, className = '', type = 'button', disabled, ...rest }) {
  return (
    <button
      type={type}
      className={`btn btn-${variant} ${size ? `btn-${size}` : ''} ${className}`}
      disabled={disabled || busy}
      {...rest}
    >
      {busy && <span className="spinner spinner-sm" aria-hidden="true" />}
      {children}
    </button>
  )
}

export function Field({ label, error, hint, children, className = '' }) {
  return (
    <label className={`field ${className}`}>
      {label && <span className="field-label">{label}</span>}
      {children}
      {hint && !error && <span className="field-hint">{hint}</span>}
      {error && <span className="field-error">{error}</span>}
    </label>
  )
}

export function Input(props) {
  return <input className="input" {...props} />
}

export function Select({ children, ...props }) {
  return (
    <select className="input" {...props}>
      {children}
    </select>
  )
}

export function Textarea(props) {
  return <textarea className="input" rows={3} {...props} />
}

export function Modal({ open, title, onClose, children, footer, wide }) {
  const t = useT()

  useEffect(() => {
    if (!open) return undefined
    const onKey = (e) => e.key === 'Escape' && onClose?.()
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open, onClose])

  if (!open) return null

  return (
    <div className="modal-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose?.()}>
      <div className={`modal ${wide ? 'modal-wide' : ''}`} role="dialog" aria-modal="true" aria-label={title}>
        <div className="modal-head">
          <h3>{title}</h3>
          <button type="button" className="icon-btn" onClick={onClose} aria-label={t('Close')}>
            ✕
          </button>
        </div>
        <div className="modal-body">{children}</div>
        {footer && <div className="modal-foot">{footer}</div>}
      </div>
    </div>
  )
}

const STATUS_TONES = {
  confirmed: 'green',
  completed: 'blue',
  pending: 'yellow',
  rejected: 'red',
  cancelled: 'gray',
  paid: 'green',
  refunded: 'blue',
  partially_refunded: 'yellow',
  failed: 'red',
  active: 'green',
  expired: 'gray',
  approved: 'green',
  not_submitted: 'gray',
  open: 'green',
  full: 'yellow',
  closed: 'gray',
  scheduled: 'yellow',
  done: 'green',
  operational: 'green',
  maintenance: 'yellow',
  out_of_order: 'red',
  authentic: 'green',
  registered: 'blue',
  already_claimed: 'red',
  unverified_distributor: 'yellow',
  identified: 'blue',
  installed: 'green',
  checks_passed: 'green',
  checks_failed: 'red',
  unknown: 'red',
  archived: 'gray',
  upgraded: 'blue',
  inactive: 'gray',
  processed: 'green',
  skipped: 'gray',
}

export function Badge({ tone = 'gray', children }) {
  return <span className={`badge badge-${tone}`}>{children}</span>
}

export function StatusBadge({ status }) {
  const t = useT()
  if (!status) return null
  const label = status.replace(/_/g, ' ')
  return <Badge tone={STATUS_TONES[status] || 'gray'}>{t(label.charAt(0).toUpperCase() + label.slice(1))}</Badge>
}

export function Empty({ icon = '○', title, text, action }) {
  return (
    <div className="empty">
      <div className="empty-icon">{icon}</div>
      {title && <h4>{title}</h4>}
      {text && <p>{text}</p>}
      {action}
    </div>
  )
}

export function Loader({ label }) {
  const t = useT()
  return (
    <div className="loader">
      <span className="spinner" />
      <span>{label || t('Loading...')}</span>
    </div>
  )
}

export function ErrorBox({ message, onRetry }) {
  const t = useT()
  if (!message) return null
  return (
    <div className="alert alert-error" role="alert">
      <span>{t(message)}</span>
      {onRetry && (
        <button type="button" className="link-btn" onClick={onRetry}>
          {t('Retry')}
        </button>
      )}
    </div>
  )
}

export function Alert({ tone = 'info', children }) {
  return <div className={`alert alert-${tone}`}>{children}</div>
}

export function Tabs({ tabs, value, onChange }) {
  return (
    <div className="tabs" role="tablist">
      {tabs.map((tab) => (
        <button
          key={tab.key}
          type="button"
          role="tab"
          aria-selected={value === tab.key}
          className={value === tab.key ? 'active' : ''}
          onClick={() => onChange(tab.key)}
        >
          {tab.label}
          {tab.count !== undefined && <span className="tab-count">{tab.count}</span>}
        </button>
      ))}
    </div>
  )
}

export function Stat({ label, value, hint, tone, icon }) {
  return (
    <div className="stat card">
      <div className="stat-top">
        <span className="stat-label">{label}</span>
        {icon && <span className="stat-icon">{icon}</span>}
      </div>
      <div className={`stat-value ${tone ? `tone-${tone}` : ''}`}>{value}</div>
      {hint && <div className="stat-hint">{hint}</div>}
    </div>
  )
}

export function Stars({ value, count }) {
  const v = Number(value || 0)
  return (
    <span className="stars" title={value ? v.toFixed(1) : ''}>
      {[1, 2, 3, 4, 5].map((i) => (
        <span key={i} className={i <= Math.round(v) ? 'on' : ''}>
          ★
        </span>
      ))}
      {count !== undefined && <span className="muted small"> ({count})</span>}
    </span>
  )
}

export function StarInput({ value, onChange }) {
  return (
    <span className="stars stars-input">
      {[1, 2, 3, 4, 5].map((i) => (
        <button type="button" key={i} className={i <= value ? 'on' : ''} onClick={() => onChange(i)} aria-label={`${i}`}>
          ★
        </button>
      ))}
    </span>
  )
}

/** The person's photo, or their initials when there is none or it cannot be loaded. */
export function Avatar({ name, src, size = 40 }) {
  const [broken, setBroken] = useState(null)
  const initials = (name || '?')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0])
    .join('')
    .toUpperCase()
  return (
    <span className="avatar" style={{ width: size, height: size, fontSize: size * 0.38 }}>
      {src && src !== broken ? <img src={src} alt="" onError={() => setBroken(src)} /> : initials}
    </span>
  )
}

export function Progress({ value, max = 100, tone }) {
  const pct = max > 0 ? Math.min(100, Math.max(0, (Number(value) / Number(max)) * 100)) : 0
  return (
    <div className="bar">
      <div className={`bar-fill ${tone ? `bg-${tone}` : ''}`} style={{ width: `${pct}%` }} />
    </div>
  )
}

export function Grid({ cols = 3, children, className = '' }) {
  return <div className={`grid grid-${cols} ${className}`}>{children}</div>
}

export const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
