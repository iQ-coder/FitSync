import { useState } from 'react'
import api, { downloadFile, errorMessage } from '../services/api'
import { useAuth } from '../lib/auth'
import { useApi } from '../lib/hooks'
import { useNotify } from '../lib/notify'
import { usePrefs } from '../lib/prefs'
import { Alert, Badge, Button, Card, Empty, ErrorBox, Loader, Page, Select, StatusBadge } from '../components/ui'

const MAX_MB = 10
const ACCEPT = '.pdf,.png,.jpg,.jpeg'
const DOC_TYPES = ['certificate', 'license', 'id_card', 'other']

export default function Verification() {
  const { t, dateTime } = usePrefs()
  const { refresh } = useAuth()
  const { toast } = useNotify()
  const { data, loading, error, reload } = useApi('/verification')
  const [docs, setDocs] = useState([{ file: null, document_type: 'certificate' }])
  const [busy, setBusy] = useState(false)
  const [formError, setFormError] = useState(null)

  const setDoc = (i, patch) => setDocs(docs.map((d, j) => (j === i ? { ...d, ...patch } : d)))

  const pickFile = (i, file) => {
    setFormError(null)
    if (!file) return
    const ext = file.name.split('.').pop().toLowerCase()
    if (!['pdf', 'png', 'jpg', 'jpeg'].includes(ext)) {
      setFormError(t('Only PDF, PNG and JPG files are accepted.'))
      return
    }
    if (file.size > MAX_MB * 1024 * 1024) {
      setFormError(t('Each file must be {mb} MB or smaller.', { mb: MAX_MB }))
      return
    }
    setDoc(i, { file })
  }

  const submit = async () => {
    const ready = docs.filter((d) => d.file)
    if (!ready.length) {
      setFormError(t('Choose at least one file.'))
      return
    }
    const fd = new FormData()
    ready.forEach((d, i) => {
      fd.append(`documents[${i}][file]`, d.file)
      fd.append(`documents[${i}][document_type]`, d.document_type)
    })
    setBusy(true)
    setFormError(null)
    try {
      await api.post('/verification', fd)
      toast(t('Documents submitted. You will be notified after the review.'))
      setDocs([{ file: null, document_type: 'certificate' }])
      reload()
      refresh()
    } catch (e) {
      setFormError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const status = data?.certification_status

  return (
    <Page eyebrow={t('TRUST & SAFETY')} title={t('Verification')} subtitle={t('Upload your certificates. An administrator reviews them and gives you the verified badge.')}>
      <ErrorBox message={error} onRetry={reload} />
      {loading && !data && <Loader />}
      {data && (
        <div className="grid grid-1-2">
          <Card title={t('Status')}>
            <div className="stack">
              <div className="verify-status">
                <span className={`verify-icon ${status}`}>{status === 'approved' ? '✓' : status === 'rejected' ? '✕' : status === 'pending' ? '◷' : '○'}</span>
                <StatusBadge status={status} />
              </div>
              {status === 'approved' && <Alert tone="success">{t('You are verified. Your profile shows the verified badge and you can publish sessions.')}</Alert>}
              {status === 'pending' && <Alert tone="info">{t('Your documents are under review. We will notify you.')}</Alert>}
              {status === 'not_submitted' && <Alert tone="warning">{t('Submit your documents to appear in search and accept bookings.')}</Alert>}
              {status === 'rejected' && !data.can_submit && (
                <Alert tone="error">{t('You have used all allowed submissions. Please contact support.')}</Alert>
              )}
              <p className="muted small">
                {t('Submissions used: {used} of {max}', { used: data.attempts_used, max: data.max_attempts })}
              </p>
            </div>
          </Card>

          <div className="stack-lg">
            {data.can_submit && (
              <Card title={t(data.attempts_used ? 'Upload again' : 'Upload documents')} subtitle={t('PDF, PNG or JPG, up to 10 MB each.')}>
                <div className="stack">
                  {docs.map((d, i) => (
                    <div key={i} className="doc-row">
                      <Select value={d.document_type} onChange={(e) => setDoc(i, { document_type: e.target.value })}>
                        {DOC_TYPES.map((type) => (
                          <option key={type} value={type}>
                            {t(type === 'id_card' ? 'ID card' : type.charAt(0).toUpperCase() + type.slice(1))}
                          </option>
                        ))}
                      </Select>
                      <label className="file-pick">
                        <input type="file" accept={ACCEPT} hidden onChange={(e) => pickFile(i, e.target.files?.[0])} />
                        {d.file ? `📄 ${d.file.name}` : t('Choose file')}
                      </label>
                      {docs.length > 1 && (
                        <button type="button" className="icon-btn" onClick={() => setDocs(docs.filter((_, j) => j !== i))}>
                          ✕
                        </button>
                      )}
                    </div>
                  ))}
                  {docs.length < 5 && (
                    <button type="button" className="link-btn" onClick={() => setDocs([...docs, { file: null, document_type: 'other' }])}>
                      + {t('Add another file')}
                    </button>
                  )}
                  {formError && <Alert tone="error">{t(formError)}</Alert>}
                  <div>
                    <Button onClick={submit} busy={busy}>
                      {t('Submit for review')}
                    </Button>
                  </div>
                </div>
              </Card>
            )}

            <Card title={t('History')}>
              {data.data.length === 0 ? (
                <Empty icon="✓" title={t('No submissions yet')} />
              ) : (
                <div className="list">
                  {data.data.map((r) => (
                    <div key={r.request_id} className="stack-sm">
                      <div className="row between wrap">
                        <strong>{t('Attempt {n}', { n: r.attempt_number })}</strong>
                        <StatusBadge status={r.status} />
                      </div>
                      <span className="muted small">
                        {t('Submitted')}: {dateTime(r.submitted_at)}
                        {r.reviewed_at && ` · ${t('Reviewed')}: ${dateTime(r.reviewed_at)}`}
                      </span>
                      {r.rejection_reason && <Alert tone="error">{t('Reason')}: {r.rejection_reason}</Alert>}
                      <div className="row gap-sm wrap">
                        {r.documents.map((d) => (
                          <button
                            type="button"
                            key={d.document_id}
                            className="chip-btn"
                            onClick={() => downloadFile(`/verification-documents/${d.document_id}`, d.original_name).catch((e) => toast(t(errorMessage(e)), 'error'))}
                          >
                            📄 {d.original_name} <Badge>{d.file_type}</Badge>
                          </button>
                        ))}
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </Card>
          </div>
        </div>
      )}
    </Page>
  )
}
