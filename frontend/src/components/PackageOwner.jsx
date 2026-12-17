import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Button } from './ui'

/** After scanning a package's own code: the buyer registers it, so a copy of the label gets caught later. */
export default function PackageOwner({ initial }) {
  const { t, dateTime } = usePrefs()
  const { toast } = useNotify()
  const [pack, setPack] = useState(initial)
  const [busy, setBusy] = useState(false)

  const run = async (method) => {
    setBusy(true)
    try {
      const { data } = await api.request({ method, url: `/supplements/packages/${pack.code}/claim` })
      setPack(data.package)
      toast(t(data.message))
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="health-box package-owner">
      {pack.mine ? (
        <>
          <strong>✓ {t('This package is yours')}</strong>
          <p className="m0 small">{t('Registered on {date}. Anyone who scans a copy of this label gets a warning.', { date: dateTime(pack.claimed_at) })}</p>
          {pack.can_undo && (
            <div>
              <Button variant="ghost" size="sm" busy={busy} onClick={() => run('delete')}>
                {t('Undo, I did not buy it')}
              </Button>
            </div>
          )}
        </>
      ) : (
        <>
          <strong>{t('Did you buy this package?')}</strong>
          <p className="m0 small">{t('Nobody has registered it yet. Register it as yours. If the same code turns up on another package, that buyer gets a warning. Only checking it in a shop? Then leave it.')}</p>
          {pack.other_checks > 0 && <p className="m0 small">{t('Other people who checked this code before you: {n}. Many checks on a sealed package can mean a copied label.', { n: pack.other_checks })}</p>}
          <div>
            <Button busy={busy} onClick={() => run('post')}>
              {t('This package is mine')}
            </Button>
          </div>
        </>
      )}
    </div>
  )
}
