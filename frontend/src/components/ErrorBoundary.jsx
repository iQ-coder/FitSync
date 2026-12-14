import { Component } from 'react'
import { useT } from '../lib/prefs'

/**
 * Catches a crash inside one page so the rest of the app (menu, top bar)
 * keeps working, instead of the whole screen going blank.
 */
class Boundary extends Component {
  state = { error: null }

  static getDerivedStateFromError(error) {
    return { error }
  }

  componentDidCatch(error, info) {
    console.error('Page crashed:', error, info?.componentStack)
  }

  render() {
    const { t, children } = this.props
    if (!this.state.error) return children

    return (
      <div className="card empty" role="alert">
        <div className="empty-icon">⚠</div>
        <h4>{t('Something went wrong on this page.')}</h4>
        <p>{t('Try again. If it keeps happening, reload the app.')}</p>
        <div className="row gap-sm">
          <button type="button" className="btn btn-primary" onClick={() => this.setState({ error: null })}>
            {t('Try again')}
          </button>
          <button type="button" className="btn btn-ghost" onClick={() => window.location.reload()}>
            {t('Reload')}
          </button>
        </div>
      </div>
    )
  }
}

export default function ErrorBoundary({ children }) {
  const t = useT()
  return <Boundary t={t}>{children}</Boundary>
}
