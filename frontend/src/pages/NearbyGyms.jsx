import { useEffect, useRef, useState } from 'react'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { Link } from '../lib/router'
import { Alert, Badge, Button, Card, Empty, ErrorBox, Field, Loader, Select, Stars } from '../components/ui'

// Fallback when the browser can't share a location (permission denied, http on a phone...).
const CITIES = [
  { key: 'damascus', name: 'Damascus', lat: 33.5138, lng: 36.2765 },
  { key: 'aleppo', name: 'Aleppo', lat: 36.2021, lng: 37.1343 },
  { key: 'homs', name: 'Homs', lat: 34.7324, lng: 36.7137 },
  { key: 'latakia', name: 'Latakia', lat: 35.5317, lng: 35.79 },
  { key: 'hama', name: 'Hama', lat: 35.1318, lng: 36.7578 },
  { key: 'tartus', name: 'Tartus', lat: 34.889, lng: 35.8866 },
  { key: 'daraa', name: 'Daraa', lat: 32.6189, lng: 36.1021 },
  { key: 'suwayda', name: 'As-Suwayda', lat: 32.709, lng: 36.5695 },
  { key: 'idlib', name: 'Idlib', lat: 35.9306, lng: 36.6339 },
  { key: 'deir', name: 'Deir ez-Zor', lat: 35.3359, lng: 40.1408 },
  { key: 'raqqa', name: 'Raqqa', lat: 35.95, lng: 39.0167 },
  { key: 'qamishli', name: 'Qamishli', lat: 37.0522, lng: 41.2311 },
]

const RADII = [1, 2, 5, 10, 25]
const NO_GYMS = []

// ~100 m precision, same as the server: better caching, no exact position stored.
const round3 = (n) => Math.round(n * 1000) / 1000

function directionsUrl(g) {
  return `https://www.google.com/maps/dir/?api=1&destination=${g.latitude},${g.longitude}`
}

export default function NearbyGyms() {
  const { t, lang, number } = usePrefs()
  const [center, setCenter] = useState(null) // { lat, lng, city? }
  const [radius, setRadius] = useState(5)
  const [locating, setLocating] = useState(false)
  const [geoError, setGeoError] = useState('')
  const [selectedId, setSelectedId] = useState(null)

  const params = center ? { lat: center.lat, lng: center.lng, radius_km: radius } : undefined
  const { data, loading, error, reload } = useApi(center ? '/gyms/nearby' : null, params)
  const gyms = data?.data || NO_GYMS

  const name = (g) => (lang === 'ar' ? g.name_ar || g.name : g.name || g.name_ar) || t('Unnamed gym')
  const distance = (km) => (km < 1 ? t('{n} m', { n: number(Math.round(km * 1000)) }) : t('{n} km', { n: number(km, 1) }))

  const locate = () => {
    setGeoError('')
    if (!navigator.geolocation || !window.isSecureContext) {
      setGeoError(t('This browser cannot share your location here. Choose your city instead.'))
      return
    }
    setLocating(true)
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setLocating(false)
        setSelectedId(null)
        setCenter({ lat: round3(pos.coords.latitude), lng: round3(pos.coords.longitude) })
      },
      (err) => {
        setLocating(false)
        setGeoError(
          err.code === 1
            ? t('Location permission was denied. Choose your city instead.')
            : t('Could not get your location. Choose your city instead.'),
        )
      },
      { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 },
    )
  }

  const pickCity = (key) => {
    const city = CITIES.find((c) => c.key === key)
    if (!city) return
    setGeoError('')
    setSelectedId(null)
    setCenter({ lat: city.lat, lng: city.lng, city: city.key })
  }

  return (
    <div className="stack">
      <Card>
        <div className="nearby-controls">
          <Button onClick={locate} busy={locating}>
            📍 {t('Use my location')}
          </Button>
          <span className="muted small">{t('or')}</span>
          <Field label={t('City')}>
            <Select value={center?.city || ''} onChange={(e) => pickCity(e.target.value)}>
              <option value="">{center && !center.city ? t('My location') : t('Choose a city')}</option>
              {CITIES.map((c) => (
                <option key={c.key} value={c.key}>
                  {t(c.name)}
                </option>
              ))}
            </Select>
          </Field>
          <Field label={t('Distance')}>
            <Select value={radius} onChange={(e) => setRadius(Number(e.target.value))}>
              {RADII.map((r) => (
                <option key={r} value={r}>
                  {t('Within {n} km', { n: r })}
                </option>
              ))}
            </Select>
          </Field>
        </div>
        {geoError && <Alert tone="warning">{geoError}</Alert>}
        <p className="muted small">{t('Your location is only used to search for gyms around you.')}</p>
      </Card>

      {!center ? (
        <Empty icon="📍" title={t('Find gyms near you')} text={t('Share your location or choose a city to see real gyms on the map.')} />
      ) : (
        <>
          <ErrorBox message={error} onRetry={reload} />
          {data && data.external_ok === false && (
            <Alert tone="warning">
              {t('Real gyms from OpenStreetMap could not be loaded right now. Showing FitSync gyms only.')}{' '}
              <Button size="sm" variant="ghost" onClick={reload}>
                {t('Try again')}
              </Button>
            </Alert>
          )}
          <div className="nearby-layout">
            <Card className="nearby-map-card">
              <GymMap
                center={center}
                radiusKm={radius}
                gyms={gyms}
                selectedId={selectedId}
                onSelect={setSelectedId}
                label={name}
                youAreHere={t(center.city ? 'City centre' : 'You are here')}
              />
              <div className="map-legend small">
                <span><i className="dot dot-fitsync" /> {t('On FitSync (book online)')}</span>
                <span><i className="dot dot-osm" /> {t('Other gyms (OpenStreetMap)')}</span>
              </div>
            </Card>

            <div className="nearby-list">
              {loading && !data ? (
                <Loader />
              ) : gyms.length === 0 ? (
                <Empty icon="⌕" title={t('No gyms found in this area')} text={t('Try a bigger distance.')} />
              ) : (
                <>
                  <p className="muted small">{t('{n} gyms found', { n: gyms.length })}</p>
                  {gyms.map((g) => (
                    <article
                      key={g.id}
                      className={`card nearby-gym ${selectedId === g.id ? 'selected' : ''}`}
                      onMouseEnter={() => setSelectedId(g.id)}
                      onFocus={() => setSelectedId(g.id)}
                    >
                      <div className="row between gap-sm">
                        <strong>{name(g)}</strong>
                        <span className="muted small nowrap">{distance(g.distance_km)}</span>
                      </div>
                      <div className="row gap-sm wrap">
                        {g.source === 'fitsync' ? <Badge tone="red">{t('On FitSync')}</Badge> : <Badge>{t('OpenStreetMap')}</Badge>}
                        {g.source === 'fitsync' && <Stars value={g.rating} count={g.reviews_count} />}
                      </div>
                      {g.address && <p className="muted small">📍 {g.address}</p>}
                      {g.opening_hours && <p className="muted small" dir="ltr">🕒 {g.opening_hours}</p>}
                      {g.phone && (
                        <p className="small">
                          ☎ <a href={`tel:${g.phone.replace(/[^\d+]/g, '')}`} dir="ltr">{g.phone}</a>
                        </p>
                      )}
                      <div className="row gap-sm wrap">
                        {g.source === 'fitsync' && (
                          <Link to={`/gyms/${g.gym_id}`} className="btn btn-primary btn-sm">
                            {t('View & book')}
                          </Link>
                        )}
                        <a className="btn btn-ghost btn-sm" href={directionsUrl(g)} target="_blank" rel="noopener noreferrer">
                          🧭 {t('Directions')}
                        </a>
                        {g.website && (
                          <a className="btn btn-ghost btn-sm" href={g.website} target="_blank" rel="noopener noreferrer nofollow">
                            🌐 {t('Website')}
                          </a>
                        )}
                      </div>
                    </article>
                  ))}
                </>
              )}
              <p className="muted small">{t('Gym data © OpenStreetMap contributors')}</p>
            </div>
          </div>
        </>
      )}
    </div>
  )
}

/**
 * Leaflet map, loaded only when this page opens so the rest of the app stays light.
 */
function GymMap({ center, radiusKm, gyms, selectedId, onSelect, label, youAreHere }) {
  const { t } = usePrefs()
  const box = useRef(null)
  const lib = useRef(null)
  const map = useRef(null)
  const layer = useRef(null)
  const markers = useRef({})
  const onSelectRef = useRef(onSelect)
  const labelRef = useRef(label)
  const [ready, setReady] = useState(false)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    onSelectRef.current = onSelect
    labelRef.current = label
  })

  useEffect(() => {
    let cancelled = false
    Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')])
      .then(([mod]) => {
        if (cancelled || !box.current) return
        const L = mod.default || mod
        lib.current = L
        map.current = L.map(box.current, { scrollWheelZoom: false })
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19,
          attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        }).addTo(map.current)
        layer.current = L.layerGroup().addTo(map.current)
        setReady(true)
      })
      .catch(() => setFailed(true))
    return () => {
      cancelled = true
      map.current?.remove()
      map.current = null
    }
  }, [])

  // Redraw markers when the search changes.
  useEffect(() => {
    if (!ready) return
    const L = lib.current
    layer.current.clearLayers()
    markers.current = {}

    L.circle([center.lat, center.lng], { radius: radiusKm * 1000, color: '#e31b23', weight: 1, fillOpacity: 0.04 }).addTo(layer.current)
    L.circleMarker([center.lat, center.lng], { radius: 7, color: '#ffffff', weight: 2, fillColor: '#2563eb', fillOpacity: 1 })
      .bindTooltip(youAreHere)
      .addTo(layer.current)

    gyms.forEach((g) => {
      const fitsync = g.source === 'fitsync'
      markers.current[g.id] = L.circleMarker([g.latitude, g.longitude], {
        radius: fitsync ? 9 : 7,
        color: '#ffffff',
        weight: 2,
        fillColor: fitsync ? '#e31b23' : '#6b7280',
        fillOpacity: 1,
      })
        .bindTooltip(labelRef.current(g))
        .on('click', () => onSelectRef.current(g.id))
        .addTo(layer.current)
    })

    // Bounds come from the centre point, not the circle: a circle can only be
    // measured after the map has a view, and on the first draw it has none yet.
    map.current.fitBounds(L.latLng(center.lat, center.lng).toBounds(radiusKm * 2000), { padding: [12, 12] })
  }, [ready, center, radiusKm, gyms, youAreHere])

  // Highlight the gym the user is looking at in the list.
  useEffect(() => {
    if (!ready) return
    Object.entries(markers.current).forEach(([id, m]) => {
      m.setStyle({ weight: id === selectedId ? 4 : 2, color: id === selectedId ? '#111827' : '#ffffff' })
      if (id === selectedId) {
        m.bringToFront()
        m.openTooltip()
      } else {
        m.closeTooltip()
      }
    })
  }, [ready, selectedId, gyms])

  if (failed) return <Alert tone="warning">{t('The map could not be loaded.')}</Alert>

  return <div ref={box} className="gym-map" role="region" aria-label={t('Map of gyms')} />
}
