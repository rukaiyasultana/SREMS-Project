import { useCallback, useEffect, useState } from 'react'
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  LoaderCircle,
  Mail,
  MapPin,
  Phone,
  RefreshCw,
  UserRound,
  XCircle,
} from 'lucide-react'

const FILTERS = ['pending', 'approved', 'rejected']

function formatDate(value) {
  if (!value) return '—'

  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString()
}

export default function AccountRequestManagement({ apiRequest }) {
  const [requests, setRequests] = useState([])
  const [selected, setSelected] = useState(null)
  const [filter, setFilter] = useState('pending')
  const [adminNotes, setAdminNotes] = useState('')
  const [loading, setLoading] = useState(true)
  const [processing, setProcessing] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const loadRequests = useCallback(async () => {
    setLoading(true)
    setError('')

    try {
      const response = await apiRequest(
        `/admin/account-requests?status=${filter}`
      )
      setRequests(Array.isArray(response?.data) ? response.data : [])
    } catch (err) {
      setError(err.message || 'Unable to load account requests.')
    } finally {
      setLoading(false)
    }
  }, [apiRequest, filter])

  useEffect(() => {
    loadRequests()
  }, [loadRequests])

  async function openRequest(id) {
    setError('')
    setNotice('')

    try {
      const response = await apiRequest(`/admin/account-requests/${id}`)
      setSelected(response?.account_request || null)
      setAdminNotes(response?.account_request?.admin_notes || '')
    } catch (err) {
      setError(err.message || 'Unable to load request details.')
    }
  }

  async function handleReview(action) {
    if (!selected?.id || processing) return

    const actionLabel = action === 'approve' ? 'approve' : 'reject'
    const confirmed = window.confirm(
      `Are you sure you want to ${actionLabel} this account request?`
    )

    if (!confirmed) return

    setProcessing(true)
    setError('')
    setNotice('')

    try {
      const response = await apiRequest(
        `/admin/account-requests/${selected.id}/${action}`,
        {
          method: 'POST',
          ...(action === 'reject'
            ? { body: JSON.stringify({ admin_notes: adminNotes }) }
            : {}),
        }
      )

      setNotice(
        action === 'approve'
          ? `${response?.message || 'Account request approved.'}`
          : response?.message || 'Account request rejected.'
      )

      setSelected(null)
      setAdminNotes('')
      await loadRequests()
    } catch (err) {
      setError(err.message || `Unable to ${actionLabel} this request.`)
    } finally {
      setProcessing(false)
    }
  }

  return (
    <section className="space-y-5">
      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
          <h1 className="text-2xl font-bold text-slate-900">
            Account Requests
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Review visitor requests and approve or reject Customer accounts.
          </p>
        </div>

        <button
          type="button"
          onClick={loadRequests}
          disabled={loading}
          className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
        >
          <RefreshCw size={16} className={loading ? 'animate-spin' : ''} />
          Refresh
        </button>
      </div>

      <div className="flex flex-wrap gap-2">
        {FILTERS.map((status) => (
          <button
            key={status}
            type="button"
            onClick={() => {
              setSelected(null)
              setFilter(status)
              setNotice('')
              setError('')
            }}
            className={`rounded-xl px-4 py-2 text-sm font-semibold capitalize transition ${
              filter === status
                ? 'bg-blue-700 text-white'
                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
            }`}
          >
            {status}
          </button>
        ))}
      </div>

      {error && (
        <div className="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          <AlertCircle size={18} className="mt-0.5 shrink-0" />
          <p>{error}</p>
        </div>
      )}

      {notice && (
        <div className="flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
          <CheckCircle2 size={18} className="mt-0.5 shrink-0" />
          <p>{notice}</p>
        </div>
      )}

      <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(320px,0.9fr)]">
        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
          <div className="border-b border-slate-100 px-5 py-4">
            <h2 className="font-bold text-slate-800">
              {filter.charAt(0).toUpperCase() + filter.slice(1)} requests
            </h2>
          </div>

          {loading ? (
            <div className="flex items-center justify-center gap-2 p-10 text-sm text-slate-500">
              <LoaderCircle size={18} className="animate-spin" />
              Loading requests...
            </div>
          ) : requests.length === 0 ? (
            <div className="flex flex-col items-center justify-center p-10 text-center">
              <Clock size={30} className="mb-3 text-slate-300" />
              <p className="font-semibold text-slate-700">No requests found</p>
              <p className="mt-1 text-sm text-slate-500">
                There are no {filter} account requests.
              </p>
            </div>
          ) : (
            <div className="divide-y divide-slate-100">
              {requests.map((request) => (
                <button
                  key={request.id}
                  type="button"
                  onClick={() => openRequest(request.id)}
                  className={`block w-full p-4 text-left transition hover:bg-slate-50 ${
                    selected?.id === request.id ? 'bg-blue-50' : 'bg-white'
                  }`}
                >
                  <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                      <p className="truncate font-semibold text-slate-800">
                        {request.name}
                      </p>
                      <p className="mt-1 truncate text-sm text-slate-500">
                        {request.email}
                      </p>
                      <p className="mt-2 text-xs text-slate-400">
                        Submitted: {formatDate(request.created_at)}
                      </p>
                    </div>
                    <span className="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold capitalize text-slate-600">
                      {request.status}
                    </span>
                  </div>
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="rounded-2xl border border-slate-200 bg-white p-5">
          {!selected ? (
            <div className="flex min-h-64 flex-col items-center justify-center text-center">
              <UserRound size={32} className="mb-3 text-slate-300" />
              <p className="font-semibold text-slate-700">
                Select an account request
              </p>
              <p className="mt-1 text-sm text-slate-500">
                Applicant details will appear here.
              </p>
            </div>
          ) : (
            <div className="space-y-5">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <p className="text-xs font-semibold uppercase tracking-wider text-blue-700">
                    Applicant details
                  </p>
                  <h2 className="mt-1 text-xl font-bold text-slate-900">
                    {selected.name}
                  </h2>
                </div>
                <span className="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold capitalize text-slate-600">
                  {selected.status}
                </span>
              </div>

              <div className="space-y-3 text-sm text-slate-700">
                <p className="flex items-start gap-3 break-all">
                  <Mail size={17} className="mt-0.5 shrink-0 text-slate-400" />
                  {selected.email}
                </p>
                <p className="flex items-start gap-3">
                  <Phone size={17} className="mt-0.5 shrink-0 text-slate-400" />
                  {selected.phone}
                </p>
                <p className="flex items-start gap-3">
                  <MapPin size={17} className="mt-0.5 shrink-0 text-slate-400" />
                  <span className="whitespace-pre-wrap">{selected.address}</span>
                </p>
              </div>

              <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">
                  Applicant message
                </p>
                <p className="mt-2 whitespace-pre-wrap rounded-xl bg-slate-50 p-3 text-sm leading-6 text-slate-700">
                  {selected.message || 'No additional message provided.'}
                </p>
              </div>

              <div className="text-xs leading-5 text-slate-400">
                Submitted: {formatDate(selected.created_at)}
                {selected.reviewed_at && (
                  <p>Reviewed: {formatDate(selected.reviewed_at)}</p>
                )}
                {selected.reviewer?.name && (
                  <p>Reviewed by: {selected.reviewer.name}</p>
                )}
                {selected.approved_user && (
                  <p>Created Customer: {selected.approved_user.email}</p>
                )}
              </div>

              {selected.status === 'pending' && (
                <>
                  <div>
                    <label className="mb-2 block text-sm font-semibold text-slate-700">
                      Admin note (optional)
                    </label>
                    <textarea
                      rows={3}
                      maxLength={2000}
                      value={adminNotes}
                      onChange={(event) => setAdminNotes(event.target.value)}
                      placeholder="Add a note when rejecting this request..."
                      className="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10"
                    />
                  </div>

                  <div className="flex flex-wrap gap-3">
                    <button
                      type="button"
                      disabled={processing}
                      onClick={() => handleReview('approve')}
                      className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                    >
                      {processing ? (
                        <LoaderCircle size={17} className="animate-spin" />
                      ) : (
                        <CheckCircle2 size={17} />
                      )}
                      Approve
                    </button>
                    <button
                      type="button"
                      disabled={processing}
                      onClick={() => handleReview('reject')}
                      className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl border border-red-200 bg-white px-4 py-3 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-60"
                    >
                      <XCircle size={17} />
                      Reject
                    </button>
                  </div>
                </>
              )}
            </div>
          )}
        </div>
      </div>
    </section>
  )
}