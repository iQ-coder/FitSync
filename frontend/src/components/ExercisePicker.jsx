import { useState } from 'react'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import { ExerciseGuideModal, ExerciseThumb } from './ExerciseGuide'
import { Button, ErrorBox, Input, Loader, Modal, Select } from './ui'

export const GROUPS = ['chest', 'back', 'legs', 'shoulders', 'arms', 'core', 'cardio', 'full_body']

export const label = (key) => key.charAt(0).toUpperCase() + key.slice(1).replace(/_/g, ' ')

/**
 * Pick one or more exercises from the library.
 * single: replace mode (one exercise, picked immediately).
 */
export default function ExercisePicker({ open, onClose, onPick, single = false }) {
  const { t } = usePrefs()
  const { data, loading, error, reload } = useApi(open ? '/exercises' : null)
  const [q, setQ] = useState('')
  const [group, setGroup] = useState('')
  const [equipment, setEquipment] = useState('')
  const [picked, setPicked] = useState([])
  const [guide, setGuide] = useState(null)

  const all = data?.data || []
  const equipmentList = [...new Set(all.map((e) => e.equipment).filter(Boolean))].sort()

  const query = q.trim().toLowerCase()
  const list = all.filter(
    (e) =>
      (!group || e.muscle_group === group) &&
      (!equipment || e.equipment === equipment) &&
      (!query || e.name.toLowerCase().includes(query) || t(e.name).toLowerCase().includes(query)),
  )

  const close = () => {
    // Escape closes only the window on top.
    if (guide) {
      setGuide(null)
      return
    }
    setPicked([])
    setQ('')
    onClose()
  }

  const toggle = (ex) => {
    if (single) {
      onPick([ex])
      close()
      return
    }
    setPicked((p) => (p.some((x) => x.exercise_id === ex.exercise_id) ? p.filter((x) => x.exercise_id !== ex.exercise_id) : [...p, ex]))
  }

  return (
    <>
    <Modal
      open={open}
      wide
      title={t(single ? 'Replace exercise' : 'Add exercises')}
      onClose={close}
      footer={
        !single && (
          <Button
            disabled={!picked.length}
            onClick={() => {
              onPick(picked)
              close()
            }}
          >
            {picked.length ? t('Add {n} exercises', { n: picked.length }) : t('Select exercises')}
          </Button>
        )
      }
    >
      <div className="stack">
        <Input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search exercises')} aria-label={t('Search exercises')} />
        <div className="chip-row" role="group" aria-label={t('Muscle group')}>
          {['', ...GROUPS].map((g) => (
            <button key={g || 'all'} type="button" className={`chip ${group === g ? 'active' : ''}`} aria-pressed={group === g} onClick={() => setGroup(g)}>
              {g ? t(label(g)) : t('All')}
            </button>
          ))}
        </div>
        <Select value={equipment} onChange={(e) => setEquipment(e.target.value)} aria-label={t('Equipment')}>
          <option value="">{t('All equipment')}</option>
          {equipmentList.map((eq) => (
            <option key={eq} value={eq}>
              {t(label(eq))}
            </option>
          ))}
        </Select>

        <ErrorBox message={error} onRetry={reload} />
        {loading && !data ? (
          <Loader />
        ) : (
          <ul className="exercise-pick-list">
            {list.map((ex) => {
              const on = picked.some((x) => x.exercise_id === ex.exercise_id)
              return (
                <li key={ex.exercise_id} className="exercise-pick-row">
                  <button type="button" className={`exercise-pick ${on ? 'on' : ''}`} aria-pressed={on} onClick={() => toggle(ex)}>
                    <ExerciseThumb name={ex.name} />
                    <span className="grow">
                      <strong>{t(ex.name)}</strong>
                      <span className="muted small">
                        {t(label(ex.muscle_group))}
                        {ex.equipment ? ` · ${t(label(ex.equipment))}` : ''}
                      </span>
                    </span>
                    {!single && <span className="pick-check">{on ? '✓' : '+'}</span>}
                  </button>
                  <button type="button" className="icon-btn" onClick={() => setGuide(ex)} title={t('How to do it')} aria-label={`${t('How to do it')}: ${t(ex.name)}`}>
                    ?
                  </button>
                </li>
              )
            })}
            {list.length === 0 && <li className="muted small">{t('No exercises match.')}</li>}
          </ul>
        )}
      </div>
    </Modal>
    {open && <ExerciseGuideModal ex={guide} onClose={() => setGuide(null)} />}
    </>
  )
}
