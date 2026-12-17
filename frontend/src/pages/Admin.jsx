import { useState } from 'react'
import { QRCodeSVG } from 'qrcode.react'
import PackageCodes from '../components/PackageCodes'
import api, { downloadFile, errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { shiftISO, todayISO, usePrefs } from '../lib/prefs'
import { ROLE_LABELS } from '../components/Layout'
import { Alert, Badge, Button, Card, Empty, ErrorBox, Field, Input, Loader, Modal, Page, Select, StatusBadge, Tabs, Textarea } from '../components/ui'

/* --------------------------------------------------------------- verifications */

export function Verifications() {
  const { t, dateTime } = usePrefs()
  const { toast } = useNotify()
  const [status, setStatus] = useState('pending')
  const { data, loading, error, reload } = useApi('/admin/verifications', { status })
  const [rejecting, setRejecting] = useState(null)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(null)
  const list = data?.data || []

  const approve = async (r) => {
    setBusy(r.request_id)
    try {
      await api.post(`/admin/verifications/${r.request_id}/approve`)
      toast(t('Provider approved.'))
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
    }
  }

  const reject = async () => {
    setBusy('reject')
    try {
      await api.post(`/admin/verifications/${rejecting.request_id}/reject`, { reason })
      toast(t('Request rejected. The provider was notified.'))
      setRejecting(null)
      setReason('')
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(null)
    }
  }

  return (
    <Page eyebrow={t('VERIFICATION OFFICER')} title={t('Certificate reviews')} subtitle={t('Check each document before approving. Rejected providers may upload once more.')}>
      <Tabs
        tabs={['pending', 'approved', 'rejected', 'all'].map((s) => ({ key: s, label: t(s.charAt(0).toUpperCase() + s.slice(1)) }))}
        value={status}
        onChange={setStatus}
      />
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data ? (
        <Loader />
      ) : list.length === 0 ? (
        <Empty icon="✓" title={t('Nothing to review')} />
      ) : (
        <div className="stack-lg">
          {list.map((r) => (
            <Card key={r.request_id}>
              <div className="row between wrap gap">
                <div>
                  <div className="row gap-sm wrap">
                    <strong>{r.provider_name}</strong>
                    <Badge tone="blue">{t(r.provider_type === 'trainer' ? 'Trainer' : 'Nutritionist')}</Badge>
                    <StatusBadge status={r.status} />
                    <Badge>{t('Attempt {n}', { n: r.attempt_number })}</Badge>
                  </div>
                  <span className="muted small">
                    {r.provider_email} · {r.specialty || '—'} · {t('Submitted')}: {dateTime(r.submitted_at)}
                  </span>
                  {r.reviewed_at && (
                    <div className="muted small">
                      {t('Reviewed by {name} on {date}', { name: r.reviewer || '—', date: dateTime(r.reviewed_at) })}
                    </div>
                  )}
                  {r.rejection_reason && <div className="small">“{r.rejection_reason}”</div>}
                </div>
                {r.status === 'pending' && (
                  <div className="row gap-sm">
                    <Button onClick={() => approve(r)} busy={busy === r.request_id}>✓ {t('Approve')}</Button>
                    <Button variant="danger" onClick={() => setRejecting(r)}>✕ {t('Reject')}</Button>
                  </div>
                )}
              </div>
              <div className="row gap-sm wrap">
                {r.documents.map((d) => (
                  <button
                    type="button"
                    key={d.document_id}
                    className="chip-btn"
                    onClick={() => downloadFile(`/verification-documents/${d.document_id}`, d.original_name).catch((e) => toast(t(errorMessage(e)), 'error'))}
                  >
                    📄 {d.original_name} <Badge>{t(d.document_type === 'id_card' ? 'ID card' : d.document_type.charAt(0).toUpperCase() + d.document_type.slice(1))}</Badge>
                  </button>
                ))}
              </div>
            </Card>
          ))}
        </div>
      )}
      <Modal
        open={Boolean(rejecting)}
        title={t('Reject {name}', { name: rejecting?.provider_name || '' })}
        onClose={() => setRejecting(null)}
        footer={<Button variant="danger" onClick={reject} busy={busy === 'reject'} disabled={reason.trim().length < 5}>{t('Reject')}</Button>}
      >
        <Field label={t('Reason (sent to the provider)')} hint={t('At least 5 characters.')}>
          <Textarea value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('e.g. The certificate is not readable')} />
        </Field>
      </Modal>
    </Page>
  )
}

/* --------------------------------------------------------------- users */

export function Users() {
  const { t, date } = usePrefs()
  const { user: me } = useAuth()
  const { toast } = useNotify()
  const [filters, setFilters] = useState({ q: '', role: '' })
  const [applied, setApplied] = useState(filters)
  const params = Object.fromEntries(Object.entries(applied).filter(([, v]) => v))
  const { data, loading, error, reload } = useApi('/admin/users', params)
  const list = data?.data || []

  const toggle = async (u) => {
    if (!window.confirm(t(u.is_active ? 'Deactivate {name}? They will be signed out.' : 'Activate {name}?', { name: u.name }))) return
    try {
      await api.put(`/admin/users/${u.id}/active`, { is_active: !u.is_active })
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  return (
    <Page eyebrow={t('ADMINISTRATION')} title={t('Users')} subtitle={t('{n} accounts', { n: list.length })}>
      <Card>
        <form className="filters" onSubmit={(e) => { e.preventDefault(); setApplied(filters) }}>
          <Field label={t('Search')}><Input value={filters.q} onChange={(e) => setFilters({ ...filters, q: e.target.value })} placeholder={t('Name or email')} /></Field>
          <Field label={t('Role')}>
            <Select value={filters.role} onChange={(e) => setFilters({ ...filters, role: e.target.value })}>
              <option value="">{t('All')}</option>
              {Object.entries(ROLE_LABELS).map(([k, v]) => <option key={k} value={k}>{t(v)}</option>)}
            </Select>
          </Field>
          <Button type="submit">{t('Search')}</Button>
        </form>
      </Card>
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Name')}</th>
                  <th>{t('Email')}</th>
                  <th>{t('Role')}</th>
                  <th>{t('Joined')}</th>
                  <th>{t('Status')}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((u) => (
                  <tr key={u.id}>
                    <td><strong>{u.name}</strong></td>
                    <td className="small">{u.email}{!u.email_verified_at && <Badge tone="yellow">{t('Unverified')}</Badge>}</td>
                    <td>{t(ROLE_LABELS[u.role] || u.role)}</td>
                    <td className="small">{date(u.created_at)}</td>
                    <td><StatusBadge status={u.is_active ? 'active' : 'inactive'} /></td>
                    <td className="end">
                      {u.id !== me.id && (
                        <Button size="sm" variant={u.is_active ? 'subtle' : 'ghost'} onClick={() => toggle(u)}>
                          {t(u.is_active ? 'Deactivate' : 'Activate')}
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
    </Page>
  )
}

/* --------------------------------------------------------------- deletion requests */

export function DeletionRequests() {
  const { t, dateTime } = usePrefs()
  const { toast } = useNotify()
  const { data, loading, error, reload } = useApi('/admin/deletion-requests')
  const list = data?.data || []

  const decide = async (r, decision) => {
    const msg = decision === 'approve' ? 'Delete the account of {name}? Personal data will be anonymised. This cannot be undone.' : 'Decline the request of {name}?'
    if (!window.confirm(t(msg, { name: r.user?.name }))) return
    try {
      const res = await api.post(`/admin/deletion-requests/${r.request_id}`, { decision })
      toast(t(res.data.message))
      reload()
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    }
  }

  return (
    <Page eyebrow={t('PRIVACY')} title={t('Deletion requests')} subtitle={t('Approving deactivates the account and anonymises personal data. Invoices are kept.')}>
      <ErrorBox message={error} onRetry={reload} />
      <Card>
        {loading && !data ? (
          <Loader />
        ) : list.length === 0 ? (
          <Empty icon="⌫" title={t('No requests')} />
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>{t('User')}</th>
                  <th>{t('Requested')}</th>
                  <th>{t('Reason')}</th>
                  <th>{t('Status')}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {list.map((r) => (
                  <tr key={r.request_id}>
                    <td>
                      <strong>{r.user?.name}</strong>
                      <div className="muted small">{r.user?.email} · {t(ROLE_LABELS[r.user?.role] || '')}</div>
                    </td>
                    <td className="small">{dateTime(r.requested_at)}</td>
                    <td className="small">{r.reason || '—'}</td>
                    <td><StatusBadge status={r.status} /></td>
                    <td className="end nowrap">
                      {r.status === 'pending' && (
                        <>
                          <Button size="sm" variant="danger" onClick={() => decide(r, 'approve')}>{t('Delete account')}</Button>
                          <Button size="sm" variant="subtle" onClick={() => decide(r, 'reject')}>{t('Decline')}</Button>
                        </>
                      )}
                    </td>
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

/* --------------------------------------------------------------- supplements registry */

export function SupplementRegistry() {
  const { t, date } = usePrefs()
  const { toast } = useNotify()
  const [tab, setTab] = useState('supplements')
  const distributors = useApi('/admin/distributors')
  const supplements = useApi('/admin/supplements')
  const [dist, setDist] = useState({ name: '', contact_info: '', approval_status: 'approved' })
  const [supp, setSupp] = useState({ distributor_id: '', name: '', brand: '', category: '', batch_number: '', barcode: '', expiry_date: shiftISO(todayISO(), 365) })
  const [qr, setQr] = useState(null)
  const [packs, setPacks] = useState(null) // the product whose package codes are open
  const [busy, setBusy] = useState(false)

  const run = async (fn, msg, after) => {
    setBusy(true)
    try {
      const res = await fn()
      toast(t(msg))
      after?.(res)
    } catch (e) {
      toast(t(errorMessage(e)), 'error')
    } finally {
      setBusy(false)
    }
  }

  const dists = distributors.data?.data || []
  const supps = supplements.data?.data || []

  return (
    <Page eyebrow={t('PRODUCT SAFETY')} title={t('Supplement registry')} subtitle={t('Register distributors and products. Give every package its own code, so copied labels can be caught.')}>
      <Tabs
        tabs={[
          { key: 'supplements', label: t('Products'), count: supps.length },
          { key: 'distributors', label: t('Distributors'), count: dists.length },
        ]}
        value={tab}
        onChange={setTab}
      />

      {tab === 'distributors' ? (
        <>
          <Card title={t('Add distributor')}>
            <form
              className="filters"
              onSubmit={(e) => {
                e.preventDefault()
                run(() => api.post('/admin/distributors', { ...dist, contact_info: dist.contact_info || null }), 'Distributor added.', () => {
                  setDist({ name: '', contact_info: '', approval_status: 'approved' })
                  distributors.reload()
                })
              }}
            >
              <Field label={t('Name')}><Input value={dist.name} onChange={(e) => setDist({ ...dist, name: e.target.value })} required /></Field>
              <Field label={t('Contact')}><Input value={dist.contact_info} onChange={(e) => setDist({ ...dist, contact_info: e.target.value })} /></Field>
              <Field label={t('Status')}>
                <Select value={dist.approval_status} onChange={(e) => setDist({ ...dist, approval_status: e.target.value })}>
                  <option value="approved">{t('Approved')}</option>
                  <option value="pending">{t('Pending')}</option>
                  <option value="rejected">{t('Rejected')}</option>
                </Select>
              </Field>
              <Button type="submit" busy={busy}>{t('Add')}</Button>
            </form>
          </Card>
          <Card>
            <table className="table">
              <thead>
                <tr>
                  <th>{t('Distributor')}</th>
                  <th>{t('Contact')}</th>
                  <th>{t('Products')}</th>
                  <th>{t('Status')}</th>
                </tr>
              </thead>
              <tbody>
                {dists.map((d) => (
                  <tr key={d.distributor_id}>
                    <td><strong>{d.name}</strong></td>
                    <td className="small">{d.contact_info || '—'}</td>
                    <td>{d.supplements_count}</td>
                    <td>
                      <Select
                        value={d.approval_status}
                        onChange={(e) => run(() => api.put(`/admin/distributors/${d.distributor_id}`, { approval_status: e.target.value }), 'Distributor updated.', () => { distributors.reload(); supplements.reload() })}
                        className="input input-sm w-auto"
                      >
                        <option value="approved">{t('Approved')}</option>
                        <option value="pending">{t('Pending')}</option>
                        <option value="rejected">{t('Rejected')}</option>
                      </Select>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
        </>
      ) : (
        <>
          <Card title={t('Register product')}>
            {dists.length === 0 && <Alert tone="info">{t('Add a distributor first.')}</Alert>}
            <form
              className="filters"
              onSubmit={(e) => {
                e.preventDefault()
                run(
                  () => api.post('/admin/supplements', { ...supp, distributor_id: Number(supp.distributor_id), brand: supp.brand || null, category: supp.category || null, batch_number: supp.batch_number || null, barcode: supp.barcode || null }),
                  'Product registered.',
                  (res) => {
                    setPacks(res.data.data)
                    setSupp({ ...supp, name: '', batch_number: '' })
                    supplements.reload()
                  }
                )
              }}
            >
              <Field label={t('Distributor')}>
                <Select value={supp.distributor_id} onChange={(e) => setSupp({ ...supp, distributor_id: e.target.value })} required>
                  <option value="">{t('Choose...')}</option>
                  {dists.map((d) => <option key={d.distributor_id} value={d.distributor_id}>{d.name}</option>)}
                </Select>
              </Field>
              <Field label={t('Product name')}><Input value={supp.name} onChange={(e) => setSupp({ ...supp, name: e.target.value })} required /></Field>
              <Field label={t('Brand')}><Input value={supp.brand} onChange={(e) => setSupp({ ...supp, brand: e.target.value })} /></Field>
              <Field label={t('Category')}><Input value={supp.category} onChange={(e) => setSupp({ ...supp, category: e.target.value })} placeholder={t('e.g. protein')} /></Field>
              <Field label={t('Batch')}><Input value={supp.batch_number} onChange={(e) => setSupp({ ...supp, batch_number: e.target.value })} /></Field>
              <Field label={t('Barcode')}><Input inputMode="numeric" maxLength={20} value={supp.barcode} onChange={(e) => setSupp({ ...supp, barcode: e.target.value })} placeholder={t('Optional')} /></Field>
              <Field label={t('Expiry date')}><Input type="date" value={supp.expiry_date} onChange={(e) => setSupp({ ...supp, expiry_date: e.target.value })} required /></Field>
              <Button type="submit" busy={busy} disabled={!dists.length}>{t('Register')}</Button>
            </form>
          </Card>
          <ErrorBox message={supplements.error} onRetry={supplements.reload} />
          <Card>
            {supplements.loading && !supplements.data ? (
              <Loader />
            ) : supps.length === 0 ? (
              <Empty icon="⌗" title={t('No products yet')} />
            ) : (
              <div className="table-wrap">
                <table className="table">
                  <thead>
                    <tr>
                      <th>{t('Product')}</th>
                      <th>{t('Distributor')}</th>
                      <th>{t('Expiry')}</th>
                      <th>{t('Scans')}</th>
                      <th>{t('Package codes')}</th>
                      <th>{t('Product code')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {supps.map((s) => (
                      <tr key={s.supplement_id}>
                        <td>
                          <strong>{s.name}</strong>
                          <div className="muted small">{[s.brand, s.category, s.batch_number, s.barcode].filter(Boolean).join(' · ')}</div>
                        </td>
                        <td>{s.distributor?.name} <StatusBadge status={s.distributor?.approval_status} /></td>
                        <td className="small">
                          {date(s.expiry_date)} {s.expiry_date < todayISO() && <Badge tone="red">{t('Expired')}</Badge>}
                        </td>
                        <td>{s.scans_count}</td>
                        <td>
                          <button type="button" className="chip-btn" onClick={() => setPacks(s)}>
                            {s.packages_count ? t('{sold} of {n} sold', { sold: s.claimed_count, n: s.packages_count }) : `+ ${t('Create codes')}`}
                          </button>
                          {s.copied_count > 0 && <Badge tone="red">{t('Maybe copied: {n}', { n: s.copied_count })}</Badge>}
                        </td>
                        <td>
                          <button type="button" className="chip-btn mono" onClick={() => setQr(s)}>⌗ {s.qr_code}</button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
        </>
      )}

      {packs && <PackageCodes product={packs} onClose={() => setPacks(null)} onChange={supplements.reload} />}

      <Modal open={Boolean(qr)} title={qr?.name || ''} onClose={() => setQr(null)} footer={<Button onClick={() => window.print()}>🖨 {t('Print label')}</Button>}>
        {qr && (
          <div className="qr-box print-area">
            <div className="qr-frame">
              <QRCodeSVG value={qr.qr_code} size={220} marginSize={2} bgColor="#ffffff" fgColor="#0b0b0d" />
            </div>
            <strong className="mono">{qr.qr_code}</strong>
            <span className="muted small">{t('Expiry')}: {date(qr.expiry_date)}</span>
          </div>
        )}
      </Modal>
    </Page>
  )
}
