import { useEffect, useState } from 'react'

/*
 * Tiny hash router (#/path?query). Hash routing works from any static
 * host and from the file system, which keeps deployment simple.
 */

function parse() {
  const raw = window.location.hash.replace(/^#/, '') || '/'
  const [path, query = ''] = raw.split('?')
  return { path: path || '/', query: new URLSearchParams(query) }
}

export function useLocation() {
  const [location, setLocation] = useState(parse)

  useEffect(() => {
    const onChange = () => setLocation(parse())
    window.addEventListener('hashchange', onChange)
    return () => window.removeEventListener('hashchange', onChange)
  }, [])

  return location
}

export function navigate(to, { replace = false } = {}) {
  const target = to.startsWith('#') ? to : `#${to}`
  if (replace) {
    window.location.replace(target)
  } else {
    window.location.hash = target
  }
}

/** Matches "/trainers/:id" against "/trainers/12" and returns { id: "12" } or null. */
export function matchPath(pattern, path) {
  const p = pattern.split('/').filter(Boolean)
  const s = path.split('/').filter(Boolean)
  if (p.length !== s.length) return null

  const params = {}
  for (let i = 0; i < p.length; i++) {
    if (p[i].startsWith(':')) params[p[i].slice(1)] = decodeURIComponent(s[i])
    else if (p[i] !== s[i]) return null
  }
  return params
}

export function Link({ to, className, children, onClick, ...rest }) {
  return (
    <a href={`#${to}`} className={className} onClick={onClick} {...rest}>
      {children}
    </a>
  )
}
