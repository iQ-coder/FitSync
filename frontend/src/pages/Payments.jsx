import { useState } from 'react'
import api, { errorMessage } from '../services/api'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Logo } from '../components/Layout'
import { Button, Card, Empty, ErrorBox, Loader, Modal, Page, Stat, StatusBadge } from '../components/ui'

function InvoiceModal({ invoice, onClose }) {
  const { t, date, money } = usePrefs()
  if (!invoice) return null
  return (
    <Modal
      open
      title={t('Invoice')}
      onClose={onClose}
      footer={<Button onClick={() => window.print()}>🖨 {t('Print / Save as PDF')}</Button>}
    >
      <div className="invoice print-area">
        <div className="row between">
          <Logo compact />
          <div className="end">
            <strong>{invoice.invoice_number}</strong>
            <div className="muted small">{date(invoice.issued_at)}</div>
          </div>
        </div>
        <hr />
        <p className="muted small m0">{t('Billed to')}</p>
        <p className="m0">
          <strong>{invoice.billed_to.name}</strong>
          <br />
          {invoice.billed_to.email}
        </p>
        <table className="table">
          <thead>
            <tr>
              <th>{t('Description')}</th>
              <th className="end">{t('Amount')}</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>{invoice.description}</td>
              <td className="end">{money(invoice.amount)}</td>
            </tr>
            <tr>
              <td>
                <strong>{t('Total')}</strong>
              </td>
              <td className="end">
                <strong>{money(invoice.amount)}</strong>
              </td>
            </tr>
            {invoice.refunded_amount > 0 && (
              <>
                <tr>
                  <td>{t('Refunded')}</td>
                  <td className="end">{money(invoice.refunded_amount)}</td>
                </tr>
                <tr>
                  <td><strong>{t('Paid after refund')}</strong></td>
                  <td className="end"><strong>{money(invoice.amount - invoice.refunded_amount)}</strong></td>
                </tr>
              </>
            )}
          </tbody>
        </table>
        <p className="muted small">
          {t('Payment method')}: {invoice.method === 'card' ? `${t('Card')} •••• ${invoice.card_last4 || ''}` : t('Cash')}
          {invoice.transaction_id && ` · ${invoice.transaction_id}`}
        </p>
      </div>
    </Modal>
  )
}

export default function Payments() {
  const { t, date, money } = usePrefs()
  const { toast } = useNotify()
  const { data, loading, error, reload } = useApi('/payments')
  const [invoice, setInvoice] = useState(null)
  const list = data?.data || []

  const open = async (p) => {
    try {
      const res = await api.get(`/payments/${p.payment_id}/invoice`)
      setInvoice(res.data.data)
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  return (
    <Page eyebrow={t('BILLING')} title={t('Payments & invoices')} subtitle={t('Every payment for sessions and memberships, with printable invoices.')}>
      <div className="grid grid-3">
        <Stat label={t('Total paid')} value={money(data?.total_paid)} icon="₪" />
        <Stat label={t('Payments')} value={list.length} icon="▤" />
        <Stat label={t('Pending (pay on arrival)')} value={list.filter((p) => p.status === 'pending').length} icon="◷" />
      </div>
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="₪" title={t('No payments yet')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Date')}</th>
                  <th>{t('Description')}</th>
                  <th>{t('Method')}</th>
                  <th>{t('Amount')}</th>
                  <th>{t('Status')}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((p) => (
                  <tr key={p.payment_id}>
                    <td>{date(p.payment_date || p.created_at)}</td>
                    <td>{p.description}</td>
                    <td>{p.method === 'card' ? `${p.card_brand || t('Card')} •••• ${p.card_last4 || ''}` : t('Cash')}</td>
                    <td>
                      {money(p.amount)}
                      {p.status === 'partially_refunded' && <div className="muted small">{t('Refunded: {amount}', { amount: money(p.refunded_amount) })}</div>}
                    </td>
                    <td>
                      <StatusBadge status={p.status} />
                    </td>
                    <td className="end">
                      {p.invoice && (
                        <Button size="sm" variant="subtle" onClick={() => open(p)}>
                          {p.invoice.invoice_number}
                        </Button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      <InvoiceModal invoice={invoice} onClose={() => setInvoice(null)} />
    </Page>
  )
}
