import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import PackageChecks from '../components/PackageChecks'
import PackageOwner from '../components/PackageOwner'
import QrScanner from '../components/QrScanner'
import { Alert, Card, Empty, ErrorBox, Loader, Page, StatusBadge } from '../components/ui'

const RESULT_TONE = { identified: 'info', unavailable: 'warning', authentic: 'success', registered: 'info', already_claimed: 'error', expired: 'error', unverified_distributor: 'warning', unknown: 'error' }
const RESULT_ICON = { identified: '⌕', unavailable: '⚠', authentic: '✓', registered: 'ℹ', already_claimed: '✕', expired: '⚠', unverified_distributor: '⚠', unknown: '✕' }

/** Tries each address in turn; shows nothing when none of them works. */
function ProductPicture({ urls, name }) {
  const [i, setI] = useState(0)
  return urls[i] ? <img key={urls[i]} src={urls[i]} alt={name} onError={() => setI(i + 1)} /> : null
}

export default function Supplements() {
  const { t, date, dateTime } = usePrefs()
  const history = useApi('/supplements/scans')
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  const verify = async (code) => {
    setBusy(true)
    setError(null)
    setResult(null)
    try {
      const res = await api.post('/supplements/verify', { code }, { timeout: 40000 })
      setResult(res.data)
      history.reload()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const s = result?.supplement
  const p = result?.product

  return (
    <Page eyebrow={t('SAFETY FIRST')} title={t('Supplement Check')} subtitle={t('Take a photo of the barcode, or scan the FitSync QR code, to check a supplement before you use it.')}>
      <div className="grid grid-2">
        <Card title={t('Scan a product')}>
          <QrScanner onScan={verify} busy={busy} barcodes placeholder={t('Barcode number or FitSync code')} />
          <p className="muted small m0">{t('Photos are read on your device and are not uploaded. Only the barcode number is looked up.')}</p>
          <ErrorBox message={error} />
        </Card>
        <Card title={t('Result')}>
          {busy ? (
            <Loader label={t('Looking up the product...')} />
          ) : !result ? (
            <Empty icon="⌗" title={t('No scan yet')} text={t('The verification result will appear here.')} />
          ) : (
            <div className="stack">
              <Alert tone={RESULT_TONE[result.result]}>
                <strong>
                  {RESULT_ICON[result.result]} {t(result.message)}
                </strong>
              </Alert>
              {p && (
                <>
                  <div className="found-product">
                    <ProductPicture key={p.barcode} urls={p.image_urls} name={p.name} />
                    <div>
                      <strong>{p.name}</strong>
                      {p.brand && <span>{p.brand}</span>}
                      {p.quantity && <span>{p.quantity}</span>}
                      <span className="muted small mono">{p.barcode}</span>
                      <span className="muted small">
                        {t('Source')}: {p.source_url ? <a href={p.source_url} target="_blank" rel="noreferrer">{p.source}</a> : p.source}
                      </span>
                    </div>
                  </div>
                  {p.off_market && <Alert tone="warning">{t('This product is listed as no longer sold. Be careful with new stock of it.')}</Alert>}
                  {result.sellers.length > 0 && <Alert tone="success">{t('Verified distributors of this product: {names}', { names: result.sellers.join(t(', ')) })}</Alert>}
                  {p.ingredients && (
                    <details>
                      <summary className="muted small">{t('Ingredients')}</summary>
                      <p className="small">{p.ingredients}</p>
                    </details>
                  )}
                  <PackageChecks key={result.scan_id} scanId={result.scan_id} onSaved={history.reload} />
                </>
              )}
              {result.result === 'authentic' && result.package && <PackageOwner key={result.scan_id} initial={result.package} />}
              {s && (
                <table className="table">
                  <tbody>
                    <tr><td className="muted">{t('Product')}</td><td>{s.name}</td></tr>
                    {s.brand && <tr><td className="muted">{t('Brand')}</td><td>{s.brand}</td></tr>}
                    {s.category && <tr><td className="muted">{t('Category')}</td><td>{s.category}</td></tr>}
                    {s.batch_number && <tr><td className="muted">{t('Batch')}</td><td>{s.batch_number}</td></tr>}
                    <tr><td className="muted">{t('Expiry date')}</td><td>{date(s.expiry_date)}</td></tr>
                    <tr>
                      <td className="muted">{t('Distributor')}</td>
                      <td>
                        {s.distributor?.name} <StatusBadge status={s.distributor?.approval_status} />
                      </td>
                    </tr>
                  </tbody>
                </table>
              )}
            </div>
          )}
        </Card>
      </div>
      <Card title={t('Scan history')}>
        {(history.data?.data || []).length === 0 ? (
          <p className="muted">{t('No scans yet.')}</p>
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Date')}</th>
                  <th>{t('Product')}</th>
                  <th>{t('Code')}</th>
                  <th>{t('Result')}</th>
                </tr>
              </thead>
              <tbody>
                {history.data.data.map((h) => (
                  <tr key={h.scan_id}>
                    <td>{dateTime(h.scan_date)}</td>
                    <td>
                      {h.product_name || '—'}
                      {h.product_brand && <div className="muted small">{h.product_brand}</div>}
                    </td>
                    <td className="mono small">{h.scanned_code}</td>
                    <td><StatusBadge status={h.verification_result} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </Page>
  )
}
