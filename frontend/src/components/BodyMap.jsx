import { useState } from 'react'
import { usePrefs } from '../lib/prefs'
import { label } from './ExercisePicker'
import { Progress } from './ui'

/*
 * Front and back of a body with the trained muscles highlighted.
 * Every shape is the right half of the figure (x = 0 is the spine) and is
 * drawn a second time mirrored, so both sides always match.
 */

const HALF_BODY =
  'M0,40 L9,44 C9,54 11,59 19,62 C32,66 45,68 49,79 C54,88 54,99 55,110 C58,124 61,136 62,150 C65,166 67,182 68,197 L70,206 C74,214 73,229 68,233 C62,234 59,222 58,207 L57,198 C53,182 50,168 48,154 C45,138 42,126 39,114 C38,130 35,146 34,160 C34,176 39,188 41,204 C44,226 43,250 38,276 C36,286 36,292 37,300 C40,318 38,336 33,356 C31,366 30,374 32,381 C36,387 39,391 36,395 L19,395 C17,386 19,376 18,366 C15,346 13,328 14,304 C14,290 12,276 8,262 C5,246 3,232 0,220 Z'

const SHOULDER = 'M36,70 C46,71 51,82 52.5,98 C53,104 51,108 47.5,108 C43,101 40,93 38,85 C36,79 35,74 36,70Z'
const FOREARM = 'M48.5,147 C52,150 56,148 59,143 C63,156 65,176 66,194 L59,196 C55,180 51,164 48.5,147Z'

const FRONT = {
  traps: ['M9.5,53 C11,60 17,63 29,67 L12,70 C9,66 9,60 9.5,53Z'],
  chest: ['M1.5,76 C10,71 24,70 33,75 C37,84 37,94 33,101 C24,109 9,109 1.5,103Z'],
  shoulders: [SHOULDER],
  biceps: ['M41,104 C45,110 50,112 53.5,111 C57,124 58,134 56.5,141 C53,146 49,144 47.5,139 C44,128 42,116 41,104Z'],
  forearms: [FOREARM],
  abs: [
    'M1.5,110 C6,111 11,111 14.5,110 L15,122 Q8,124 1.5,123Z',
    'M1.5,126 Q8,127 15,125 L15,138 Q8,140 1.5,139Z',
    'M1.5,142 Q8,143 15,141 L15,155 Q8,157 1.5,156Z',
    'M1.5,159 Q8,160 15,158 C15,176 9,194 1.5,206Z',
  ],
  obliques: ['M18,110 C25,110 32,107 36,102 C36,122 32,142 31,160 C32,171 35,180 37,189 C28,186 21,177 18.5,164Z'],
  adductors: ['M3,214 C9,219 15,231 16,246 C17,258 16,266 13.5,272 C10,256 6,238 3,214Z'],
  quads: [
    'M38,198 C42,222 41,250 36,272 C33,279 30,276 30.5,269 C33.5,246 33.5,222 30.5,204Z',
    'M28,205 C31,224 31,248 28,270 C26,283 19,284 17.5,274 C20,256 19,240 16,228 C14,221 11,215 8,211 C16,211 23,209 28,205Z',
  ],
  calves: ['M34,304 C38,320 37,336 32,352 C30,340 29,320 30.5,306Z', 'M17.5,306 C15.5,324 17,338 21,352 C24,336 23,318 21.5,307Z'],
}

const BACK = {
  traps: ['M1.5,48 L8,50 C10,59 18,63 33,67 C24,74 16,84 10.5,96 C7,108 4,118 1.5,126Z'],
  shoulders: [SHOULDER],
  upper_back: ['M35,72 C35,82 38,92 38.5,102 C30,104 21,102 13,98 C18,86 26,77 35,72Z'],
  lats: ['M11.5,101 C20,106 30,108 37,106 C38,124 34,142 30,154 C20,150 10,138 5,124 C8,116 10,109 11.5,101Z'],
  lower_back: ['M1.5,131 C6,141 16,153 28,158 C27,166 25,172 20,176 C12,176 6,180 1.5,186Z'],
  triceps: ['M40.5,102 C45,110 50,112 53.5,110 C57,124 59,136 58,143 C53,148 49,145 47.5,140 C44,128 42,116 40.5,102Z'],
  forearms: [FOREARM],
  abductors: ['M31,164 C33,174 38,185 39,197 C34,186 28,180 21,178.5 C26,175 29,170 31,164Z'],
  glutes: ['M1.5,190 C8,182 20,180 29,184 C36,191 40,204 40,216 C32,228 12,231 1.5,221Z'],
  hamstrings: [
    'M25,231 C31,230 36,228 40,223 C42,244 40,262 35,282 C30,282 28,260 25,231Z',
    'M5,229 C11,232 17,233 22.5,232 C25,254 26,268 22,284 C17,282 12,258 5,229Z',
  ],
  calves: ['M27,298 C34,296 38,302 38,316 C38,330 34,342 30,346 C26.5,332 26.5,314 27,298Z', 'M24.5,298 C18,296 15,306 15.5,318 C16,332 20,342 26,346 C25.5,330 24.5,314 24.5,298Z'],
}

function Figure({ shapes, levels, active, onActive, title, caption }) {
  const half = (
    <>
      <path className="body-skin" d={HALF_BODY} />
      {Object.entries(shapes).map(([muscle, paths]) => (
        <g
          key={muscle}
          className={`muscle level-${levels[muscle] || 0} ${active === muscle ? 'active' : ''}`}
          onMouseEnter={onActive && (() => onActive(muscle))}
          onClick={onActive && (() => onActive(muscle))}
        >
          {paths.map((d) => (
            <path key={d} d={d} />
          ))}
        </g>
      ))}
    </>
  )
  return (
    <figure>
      <svg viewBox="-78 4 156 396" role="img" aria-label={title}>
        <ellipse className="body-skin" cx="0" cy="27" rx="14.5" ry="19.5" />
        <g>{half}</g>
        <g transform="scale(-1,1)">{half}</g>
      </svg>
      {caption && <figcaption className="muted small">{caption}</figcaption>}
    </figure>
  )
}

/** muscle -> colour step 1-4 */
function levelsOf(muscles, fullAt) {
  const onBody = muscles.filter((m) => FRONT[m.muscle] || BACK[m.muscle])
  const top = Math.max(fullAt, ...onBody.map((m) => m.sets))
  return Object.fromEntries(onBody.map((m) => [m.muscle, Math.max(1, Math.ceil((m.sets / top) * 4))]))
}

/** Tiny front and back figures without labels, for a button. */
export function MiniBody({ muscles, fullAt = 1 }) {
  const levels = levelsOf(muscles, fullAt)
  return (
    <span className="mini-body" aria-hidden="true">
      <Figure shapes={FRONT} levels={levels} />
      <Figure shapes={BACK} levels={levels} />
    </span>
  )
}

function setsText(n, shown, lang) {
  if (lang !== 'ar') return `${shown} ${n === 1 ? 'set' : 'sets'}`
  if (n === 1) return 'مجموعة واحدة'
  if (n === 2) return 'مجموعتان'
  return `${shown} ${n >= 3 && n <= 10 ? 'مجموعات' : 'مجموعة'}`
}

/**
 * muscles: [{ muscle, sets }] sorted by sets, from the API.
 * The list keeps the numbers readable without relying on colour.
 * fullAt: sets needed for the strongest colour, so a live workout fills in step by step.
 */
export default function BodyMap({ muscles, limit = 6, fullAt = 1 }) {
  const { t, number, lang } = usePrefs()
  const [active, setActive] = useState(null)
  const [all, setAll] = useState(false)

  const sets = Object.fromEntries(muscles.map((m) => [m.muscle, m.sets]))
  const onBody = muscles.filter((m) => FRONT[m.muscle] || BACK[m.muscle])
  const levels = levelsOf(muscles, fullAt)
  const name = (m) => t(label(m))
  const amount = (n) => setsText(n, number(n, 1), lang)
  const summary = onBody.map((m) => `${name(m.muscle)}: ${amount(m.sets)}`).join(', ')
  const shown = all ? muscles : muscles.slice(0, limit)
  const figure = { levels, active, onActive: setActive }

  return (
    <div className="body-map" onMouseLeave={() => setActive(null)}>
      <div className="body-figures">
        <Figure {...figure} shapes={FRONT} title={`${t('Front of the body')}. ${summary}`} caption={t('Front view')} />
        <Figure {...figure} shapes={BACK} title={`${t('Back of the body')}. ${summary}`} caption={t('Back view')} />
      </div>
      <div className="body-legend small">
        {active ? (
          <span>
            <strong>{name(active)}</strong> · {sets[active] ? amount(sets[active]) : t('Not trained')}
          </span>
        ) : (
          <>
            <span className="muted">{t('Fewer sets')}</span>
            {[1, 2, 3, 4].map((l) => (
              <i key={l} className={`level-${l}`} />
            ))}
            <span className="muted">{t('More sets')}</span>
          </>
        )}
      </div>
      <div className="stack-sm">
        {shown.map((m) => (
          <div key={m.muscle} onMouseEnter={() => setActive(m.muscle)}>
            <div className="row between small">
              <span>{name(m.muscle)}</span>
              <span className="muted">{amount(m.sets)}</span>
            </div>
            <Progress value={m.sets} max={Math.max(1, muscles[0].sets)} />
          </div>
        ))}
        {muscles.length > limit && (
          <button type="button" className="link-btn" onClick={() => setAll(!all)}>
            {all ? t('Show less') : t('+{n} more', { n: muscles.length - limit })}
          </button>
        )}
        <p className="muted small m0">{t('Helper muscles count as half a set. Warm-ups are not counted.')}</p>
      </div>
    </div>
  )
}
