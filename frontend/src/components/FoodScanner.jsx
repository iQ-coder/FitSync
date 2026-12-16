import { useState } from 'react'
import api, { errorMessage, fieldErrors } from '../services/api'
import { usePrefs } from '../lib/prefs'
import QrScanner from './QrScanner'
import { Alert, Button, Field, Input, Loader } from './ui'

const VALUES = [
  ['calories_per_100g', 'Calories (kcal)'],
  ['protein_per_100g', 'Protein (g)'],
  ['carbs_per_100g', 'Carbs (g)'],
  ['fat_per_100g', 'Fat (g)'],
]

const WHY = {
  unknown: 'This product is not in the food database yet. Type the values from its label once, and scanning it will work from then on.',
  incomplete: 'The database has no usable nutrition values for this product. Type them from its label once, and scanning it will work from then on.',
  unavailable: 'The food database could not be reached. Try again, or type the values from the label.',
}

/** Finds a packaged food by its barcode, or lets the user type in its label. Calls onFood(food). */
export default function FoodScanner({ onFood }) {
  const { t } = usePrefs()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [label, setLabel] = useState(null) // { why, barcode, name }

  const lookUp = async (code) => {
    setBusy(true)
    setError(null)
    setLabel(null)
    try {
      const { data } = await api.post('/foods/barcode', { code }, { timeout: 40000 })
      if (data.result === 'found') onFood(data.food)
      else setLabel({ why: data.result, barcode: data.barcode, name: data.food?.name || '' })
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="stack food-scanner">
      {busy ? <Loader label={t('Looking up the product...')} /> : !label && <QrScanner onScan={lookUp} barcodes placeholder={t('Barcode number')} />}
      {error && <Alert tone="error">{t(error)}</Alert>}
      {label ? (
        <>
          {label.why && <Alert tone="warning">{t(WHY[label.why])}</Alert>}
          <LabelForm key={label.barcode || 'own'} barcode={label.barcode} initialName={label.name} onFood={onFood} />
          <button type="button" className="text-button" onClick={() => setLabel(null)}>
            {t('Scan again')}
          </button>
        </>
      ) : (
        !busy && (
          <button type="button" className="text-button" onClick={() => setLabel({ name: '' })}>
            {t('No barcode? Type the values from the label')}
          </button>
        )
      )}
    </div>
  )
}

function LabelForm({ barcode, initialName, onFood }) {
  const { t } = usePrefs()
  const [form, setForm] = useState({ name: initialName })
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const save = async (e) => {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    setError(null)
    try {
      const { data } = await api.post('/foods/custom', { ...form, barcode })
      onFood(data.food)
    } catch (err) {
      setErrors(fieldErrors(err))
      setError(errorMessage(err))
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} className="label-form">
      <Field label={t('Product name')} error={errors.name && t(errors.name)}>
        <Input value={form.name} maxLength={120} required onChange={(e) => setForm({ ...form, name: e.target.value })} />
      </Field>
      <p className="muted small m0">{t('Use the "per 100 g" (or 100 ml) column of the label.')}</p>
      <div className="label-grid">
        {VALUES.map(([key, text]) => (
          <Field key={key} label={t(text)} error={errors[key] && t(errors[key])}>
            <Input type="number" inputMode="decimal" min="0" max={key === 'calories_per_100g' ? 900 : 100} step="0.01" required value={form[key] ?? ''} onChange={(e) => setForm({ ...form, [key]: e.target.value })} />
          </Field>
        ))}
      </div>
      {error && !Object.keys(errors).length && <Alert tone="error">{t(error)}</Alert>}
      <Button type="submit" busy={busy}>
        {t('Save food')}
      </Button>
    </form>
  )
}
