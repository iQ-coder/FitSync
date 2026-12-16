import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { usePrefs } from '../lib/prefs'
import { Alert, Button, ErrorBox, Field, Input } from './ui'

const PROBLEMS = {
  matches: 'The package does not match the product of this barcode.',
  sealed: 'The seal is open, broken or missing.',
  batch: 'The batch number is missing or has been changed.',
  no_expiry: 'There is no expiry date.',
  expired: 'It is past its expiry date.',
}

/** After a barcode scan: what to look at on the package, since a barcode alone proves nothing. */
export default function PackageChecks({ scanId, onSaved }) {
  const { t } = usePrefs()
  const [answers, setAnswers] = useState({})
  const [expiry, setExpiry] = useState('')
  const [noExpiry, setNoExpiry] = useState(false)
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  const questions = [
    ['matches', t('Do the name, flavour and size match your package, and the picture if there is one?')],
    ['sealed', t('Is the seal under the lid closed and undamaged?')],
    ['batch', t('Is a batch (lot) number printed clearly, not on a sticker over another one?')],
  ]
  const complete = questions.every(([k]) => k in answers) && (expiry || noExpiry)
  const answer = (key, value) => {
    setResult(null)
    setAnswers((a) => ({ ...a, [key]: value }))
  }

  const save = async (e) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const res = await api.patch(`/supplements/scans/${scanId}`, { ...answers, expiry_date: noExpiry ? null : expiry })
      setResult(res.data)
      onSaved?.()
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className="stack package-checks" onSubmit={save}>
      <strong>{t('Check your package')}</strong>
      {questions.map(([key, text]) => (
        <fieldset key={key}>
          <legend>{text}</legend>
          <div className="seg">
            {[true, false].map((v) => (
              <button key={String(v)} type="button" className={answers[key] === v ? 'active' : ''} aria-pressed={answers[key] === v} onClick={() => answer(key, v)}>
                {v ? t('Yes') : t('No')}
              </button>
            ))}
          </div>
        </fieldset>
      ))}
      <Field label={t('Expiry date on the package')}>
        <Input
          type="date"
          value={expiry}
          disabled={noExpiry}
          onChange={(e) => {
            setResult(null)
            setExpiry(e.target.value)
          }}
        />
      </Field>
      <label className="row gap-sm">
        <input
          type="checkbox"
          checked={noExpiry}
          onChange={(e) => {
            setResult(null)
            setNoExpiry(e.target.checked)
          }}
        />
        {t('No expiry date is printed')}
      </label>
      <ErrorBox message={error} />
      {!result ? (
        <Button type="submit" busy={busy} disabled={!complete}>
          {t('See the result')}
        </Button>
      ) : result.problems.length ? (
        <Alert tone="error">
          <strong>{t('Do not use it. Take it back to the seller or show it to a pharmacist.')}</strong>
          <ul>
            {result.problems.map((p) => (
              <li key={p}>{t(PROBLEMS[p])}</li>
            ))}
          </ul>
        </Alert>
      ) : (
        <Alert tone="success">
          <strong>{t('No warning signs found.')}</strong>{' '}
          {t('This is not a guarantee: a good copy can pass these checks. Buy from a seller you trust.')}
        </Alert>
      )}
    </form>
  )
}
