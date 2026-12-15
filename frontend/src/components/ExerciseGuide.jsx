import { useState } from 'react'
import { exercisePicture, exerciseVideo } from '../lib/exerciseMedia'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { Modal } from './ui'

const label = (key) => key.charAt(0).toUpperCase() + key.slice(1).replace(/_/g, ' ')

/** Small round picture; falls back to the first letter (custom exercises). */
export function ExerciseThumb({ name }) {
  const pic = exercisePicture(name)
  return (
    <span className={`exercise-avatar ${pic ? 'has-pic' : ''}`} aria-hidden="true">
      {pic ? <img src={pic.thumb} alt="" width="44" height="44" loading="lazy" /> : name.charAt(0)}
    </span>
  )
}

/** The moving picture. Tap to pause. With "reduce motion" on, the frames are shown side by side. */
export function ExercisePicture({ name }) {
  const { t } = usePrefs()
  const [paused, setPaused] = useState(false)
  const pic = exercisePicture(name)
  if (!pic) return null
  const style = { backgroundImage: `url("${pic.strip}")`, '--frames': pic.frames }
  const alt = t('Picture of {name}', { name: t(name) })
  if (pic.frames === 1) return <div className="exercise-pic" style={style} role="img" aria-label={alt} />
  return (
    <button
      type="button"
      className={`exercise-pic moving frames-${pic.frames} ${paused ? 'paused' : ''}`}
      style={style}
      aria-label={`${alt}. ${t(paused ? 'Play' : 'Pause')}`}
      onClick={() => setPaused((p) => !p)}
    >
      <span className="pic-state" aria-hidden="true">{paused ? '▶' : '❚❚'}</span>
    </button>
  )
}

/** Picture, steps and video link for one exercise. */
export function ExerciseHowTo({ ex }) {
  const { t, lang } = usePrefs()
  const video = exerciseVideo({ en: ex.name, ar: t(ex.name) }, ex.video_url, lang)
  const [main = [], helpers = []] = ex.muscles || []
  const names = (list) => list.map((m) => t(label(m))).join(lang === 'ar' ? '، ' : ', ')
  return (
    <div className="exercise-howto">
      <ExercisePicture name={ex.name} />
      <div className="stack">
        {ex.instructions && <p className="m0">{t(ex.instructions)}</p>}
        {main.length > 0 && (
          <p className="muted small m0">
            <strong>{t('Main muscles')}:</strong> {names(main)}
            {helpers.length > 0 && (
              <>
                <br />
                <strong>{t('Helper muscles')}:</strong> {names(helpers)}
              </>
            )}
          </p>
        )}
        <a className="btn btn-primary video-link" href={video.url} target="_blank" rel="noopener noreferrer">
          ▶ {t(video.own ? 'Watch video' : 'Watch how to do it on YouTube')}
        </a>
      </div>
    </div>
  )
}

/** The same guide in a window. Steps come from the exercise library when the caller does not have them. */
export function ExerciseGuideModal({ ex, onClose }) {
  const { t } = usePrefs()
  const { data } = useApi(ex && (!ex.instructions || !ex.muscles) ? '/exercises' : null)
  if (!ex) return null
  const found = data?.data?.find((e) => e.exercise_id === ex.exercise_id)
  return (
    <Modal open title={t(ex.name)} onClose={onClose}>
      <ExerciseHowTo
        ex={{
          name: ex.name,
          instructions: ex.instructions || found?.instructions,
          muscles: ex.muscles || found?.muscles,
          video_url: ex.video_url || found?.video_url,
        }}
      />
    </Modal>
  )
}

/** Tappable picture that opens the guide. */
export function ExerciseGuideButton({ ex }) {
  const { t } = usePrefs()
  const [open, setOpen] = useState(false)
  return (
    <>
      <button type="button" className="guide-btn" onClick={() => setOpen(true)} title={t('How to do it')} aria-label={`${t('How to do it')}: ${t(ex.name)}`}>
        <ExerciseThumb name={ex.name} />
        <span className="guide-mark" aria-hidden="true">?</span>
      </button>
      {open && <ExerciseGuideModal ex={ex} onClose={() => setOpen(false)} />}
    </>
  )
}
