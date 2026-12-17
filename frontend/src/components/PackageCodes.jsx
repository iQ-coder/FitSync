import { useState } from 'react'
import { createPortal } from 'react-dom'
import { QRCodeSVG } from 'qrcode.react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Alert, Badge, Button, ErrorBox, Field, Input, Loader, Modal } from './ui'

function Label({ code, product }) {
  const { t, date } = usePrefs()
  return (
    <div className="package-label">
      <QRCodeSVG value={code} size={92} marginSize={2} bgColor="#ffffff" fgColor="#000000" />
      <div>
        <strong>{product.name}</strong>
        {product.batch_number && <span>{t('Batch')}: {product.batch_number}</span>}
        <span>{t('Expiry')}: {date(product.expiry_date)}</span>
        <span className="mono" dir="ltr">{code}</span>
      </div>
    </div>
  )
}

/** Admin: make one code per physical package and print the labels. */
export default function PackageCodes({ product, onClose, onChange }) {
  const { t, date, number } = usePrefs()
  const { toast } = useNotify()
  const { data, loading, error, reload } = useApi(`/admin/supplements/${product.supplement_id}/packages`)
  const [count, setCount] = useState('24')
  const [busy, setBusy] = useState(false)
  const [labels, setLabels] = useState(null) // codes on the print sheet
  const list = data?.data || []
  const free = list.filter((p) => !p.claimed_at).map((p) => p.code)

  const create = async (e) => {
    e.preventDefault()
    setBusy(true)
    try {
      const res = await api.post(`/admin/supplements/${product.supplement_id}/packages`, { count: Number(count) })
      toast(t('Package codes created.'))
      setLabels(res.data.codes)
      reload()
      onChange()
    } catch (err) {
      toast(t(errorMessage(err)), 'error')
    } finally {
      setBusy(false)
    }
  }

  if (labels) {
    const sheet = labels.map((code) => <Label key={code} code={code} product={product} />)
    return (
      <Modal
        open
        wide
        title={t('Labels to print: {n}', { n: number(labels.length) })}
        onClose={() => setLabels(null)}
        footer={<Button onClick={() => window.print()}>🖨 {t('Print labels')}</Button>}
      >
        <Alert tone="info">{t('Put each label inside the lid or under the seal, so it can only be copied by opening the package.')}</Alert>
        <div className="label-sheet">{sheet}</div>
        {/* Printed on its own: a scrolling window would be cut off after one page. */}
        {createPortal(<div className="label-sheet print-sheet">{sheet}</div>, document.body)}
      </Modal>
    )
  }

  return (
    <Modal open wide title={`${t('Package codes')} · ${product.name}`} onClose={onClose}>
      <div className="stack">
        <form className="filters" onSubmit={create}>
          <Field label={t('How many packages?')}>
            <Input type="number" inputMode="numeric" min="1" max="200" value={count} onChange={(e) => setCount(e.target.value)} required />
          </Field>
          <Button type="submit" busy={busy}>
            {t('Create codes')}
          </Button>
          {free.length > 0 && (
            <Button variant="ghost" onClick={() => setLabels(free)}>
              🖨 {t('Labels not registered yet: {n}', { n: number(free.length) })}
            </Button>
          )}
        </form>
        <ErrorBox message={error} onRetry={reload} />
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <p className="muted m0">{t('No package codes yet.')}</p>
        ) : (
          <div className="table-wrap code-list">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Code')}</th>
                  <th>{t('Registered by a buyer')}</th>
                  <th>{t('Status')}</th>
                </tr>
              </thead>
              <tbody>
                {list.map((p) => (
                  <tr key={p.package_id}>
                    <td className="mono small">{p.code}</td>
                    <td className="small">{p.claimed_at ? date(p.claimed_at.slice(0, 10)) : '—'}</td>
                    <td>
                      {p.warnings > 0 ? (
                        <Badge tone="red">{t('Maybe copied ({n} scans)', { n: p.warnings })}</Badge>
                      ) : p.claimed_at ? (
                        <Badge tone="green">{t('Sold')}</Badge>
                      ) : (
                        <Badge>{t('Unused')}</Badge>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </Modal>
  )
}
