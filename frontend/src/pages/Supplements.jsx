import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { usePrefs } from '../lib/prefs'
import QrScanner from '../components/QrScanner'
import { Alert, Card, Empty, ErrorBox, Page, StatusBadge } from '../components/ui'

const RESULT_TONE = { authentic: 'success', expired: 'error', unverified_distributor: 'warning', unknown: 'error' }
const RESULT_ICON = { authentic: '✓', expired: '⚠', unverified_distributor: '⚠', unknown: '✕' }

export default function Supplements() {
  const { t, date, dateTime } = usePrefs()
  const history = useApi('/supplements/scans')
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  const verify = async (code) => {
    setBusy(true)
    setError(null)
    try {
      const res = await api.post('/supplements/verify', { code })
      setResult(res.data)
      history.reload()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const s = result?.supplement

  return (
    <Page eyebrow={t('SAFETY FIRST')} title={t('Supplement Check')} subtitle={t('Scan the QR code on the package to check it is authentic, in date and from a verified distributor.')}>
      <div className="grid grid-2">
        <Card title={t('Scan a product')}>
          <QrScanner onScan={verify} busy={busy} placeholder="FS-SUP-XXXXXXXXXXXXXXXX" />
          <ErrorBox message={error} />
        </Card>
        <Card title={t('Result')}>
          {!result ? (
            <Empty icon="⌗" title={t('No scan yet')} text={t('The verification result will appear here.')} />
          ) : (
            <div className="stack">
              <Alert tone={RESULT_TONE[result.result]}>
                <strong>
                  {RESULT_ICON[result.result]} {t(result.message)}
                </strong>
              </Alert>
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
                    <td>{h.supplement?.name || '—'}</td>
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
