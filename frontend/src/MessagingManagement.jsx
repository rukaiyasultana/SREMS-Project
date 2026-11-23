import { useCallback, useEffect, useState } from 'react'
import {
  AlertCircle,
  LoaderCircle,
  Mail,
  MessageSquare,
  RefreshCw,
  Send,
  UserRound,
} from 'lucide-react'

function formatMessageTime(value) {
  if (!value) return ''

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return ''

  return date.toLocaleString()
}

export default function MessagingManagement({ apiRequest, isAdmin, user }) {
  const [conversations, setConversations] = useState([])
  const [selectedConversation, setSelectedConversation] = useState(null)
  const [messages, setMessages] = useState([])
  const [draft, setDraft] = useState('')
  const [loading, setLoading] = useState(true)
  const [threadLoading, setThreadLoading] = useState(false)
  const [sending, setSending] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const currentUserId = Number(user?.id)

  const loadConversations = useCallback(async () => {
    setLoading(true)
    setError('')

    try {
      const response = await apiRequest('/admin/conversations')
      const list = Array.isArray(response?.data) ? response.data : []

      setConversations(list)


    } catch (err) {
      setError(err.message || 'Unable to load customer conversations.')
    } finally {
      setLoading(false)
    }
  }, [apiRequest])

  const loadCustomerConversation = useCallback(async () => {
    setLoading(true)
    setError('')

    try {
      const response = await apiRequest('/messages/conversation')
      const conversation = response?.conversation || null

      setSelectedConversation(conversation)
      setMessages(conversation?.messages || [])
    } catch (err) {
      setError(err.message || 'Unable to load your conversation.')
    } finally {
      setLoading(false)
    }
  }, [apiRequest])

  const loadAdminThread = useCallback(async (conversationId) => {
    setThreadLoading(true)
    setError('')

    try {
      const response = await apiRequest(
        `/admin/conversations/${conversationId}`
      )

      const conversation = response?.conversation || null

      setSelectedConversation(conversation)
      setMessages(conversation?.messages || [])
      await loadConversations()
    } catch (err) {
      setError(err.message || 'Unable to load this conversation.')
    } finally {
      setThreadLoading(false)
    }
  }, [apiRequest, loadConversations])

  const refresh = useCallback(() => {
    if (isAdmin) {
      loadConversations()
    } else {
      loadCustomerConversation()
    }
  }, [isAdmin, loadConversations, loadCustomerConversation])

  useEffect(() => {
    Promise.resolve().then(refresh)
  }, [refresh])

  async function handleSend(event) {
    event.preventDefault()

    const body = draft.trim()

    if (!body || sending) return

    setSending(true)
    setError('')
    setNotice('')

    try {
      if (isAdmin) {
        if (!selectedConversation?.id) {
          throw new Error('Select a customer conversation first.')
        }

        await apiRequest(
          `/admin/conversations/${selectedConversation.id}/messages`,
          {
            method: 'POST',
            body: JSON.stringify({ body }),
          }
        )

        setDraft('')
        await loadAdminThread(selectedConversation.id)
      } else {
        await apiRequest('/messages/conversation', {
          method: 'POST',
          body: JSON.stringify({ body }),
        })

        setDraft('')
        await loadCustomerConversation()
      }

      setNotice('Message sent successfully.')
    } catch (err) {
      setError(err.message || 'Unable to send the message.')
    } finally {
      setSending(false)
    }
  }

  function renderMessages() {
    if (threadLoading) {
      return (
        <div className="flex items-center justify-center gap-2 p-10 text-sm text-slate-500">
          <LoaderCircle size={18} className="animate-spin" />
          Loading conversation...
        </div>
      )
    }

    if (messages.length === 0) {
      return (
        <div className="flex min-h-64 flex-col items-center justify-center p-8 text-center">
          <MessageSquare size={34} className="mb-3 text-slate-300" />
          <p className="font-semibold text-slate-700">No messages yet</p>
          <p className="mt-1 text-sm text-slate-500">
            {isAdmin
              ? 'This conversation does not contain any messages.'
              : 'Send a message to start a conversation with Admin.'}
          </p>
        </div>
      )
    }

    return (
      <div className="space-y-4 p-4 sm:p-6">
        {messages.map((message) => {
          const isOwnMessage = Number(message.sender_id) === currentUserId

          return (
            <div
              key={message.id}
              className={`flex ${isOwnMessage ? 'justify-end' : 'justify-start'}`}
            >
              <div
                className={`max-w-[85%] rounded-2xl px-4 py-3 sm:max-w-[75%] ${
                  isOwnMessage
                    ? 'rounded-br-md bg-blue-600 text-white'
                    : 'rounded-bl-md border border-slate-200 bg-white text-slate-800'
                }`}
              >
                <p className={`mb-1 text-xs font-semibold ${
                  isOwnMessage ? 'text-blue-100' : 'text-slate-500'
                }`}>
                  {message.sender?.name || (isOwnMessage ? 'You' : 'Admin')}
                </p>

                <p className="whitespace-pre-wrap break-words text-sm leading-6">
                  {message.body}
                </p>

                <p className={`mt-2 text-[10px] ${
                  isOwnMessage ? 'text-blue-100' : 'text-slate-400'
                }`}>
                  {formatMessageTime(message.created_at)}
                </p>
              </div>
            </div>
          )
        })}
      </div>
    )
  }

  return (
    <section className="space-y-5">
      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
          <h1 className="text-2xl font-bold text-slate-900">
            {isAdmin ? 'Customer Messages' : 'Messages'}
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            {isAdmin
              ? 'View and reply to customer conversations.'
              : 'Contact the Admin and view your message history.'}
          </p>
        </div>

        <button
          type="button"
          onClick={refresh}
          disabled={loading}
          className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
        >
          <RefreshCw size={16} className={loading ? 'animate-spin' : ''} />
          Refresh
        </button>
      </div>

      {error && (
        <div className="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
          <AlertCircle size={18} className="mt-0.5 shrink-0" />
          <span>{error}</span>
        </div>
      )}

      {notice && (
        <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">
          {notice}
        </div>
      )}

      {isAdmin ? (
        <div className="grid min-h-[520px] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:grid-cols-[320px_minmax(0,1fr)]">
          <aside className="border-b border-slate-200 lg:border-b-0 lg:border-r">
            <div className="border-b border-slate-100 p-4">
              <h2 className="font-bold text-slate-800">Conversations</h2>
              <p className="mt-1 text-xs text-slate-500">
                {conversations.length} loaded conversations
              </p>
            </div>

            <div className="max-h-[420px] overflow-y-auto lg:max-h-[600px]">
              {loading ? (
                <div className="flex items-center justify-center gap-2 p-8 text-sm text-slate-500">
                  <LoaderCircle size={18} className="animate-spin" />
                  Loading...
                </div>
              ) : conversations.length === 0 ? (
                <div className="p-8 text-center">
                  <Mail size={30} className="mx-auto mb-3 text-slate-300" />
                  <p className="text-sm font-semibold text-slate-700">
                    No conversations
                  </p>
                  <p className="mt-1 text-xs text-slate-500">
                    Customer messages will appear here.
                  </p>
                </div>
              ) : (
                conversations.map((conversation) => {
                  const lastMessage = conversation.messages?.[0]
                  const active =
                    Number(selectedConversation?.id) === Number(conversation.id)

                  return (
                    <button
                      key={conversation.id}
                      type="button"
                      onClick={() => loadAdminThread(conversation.id)}
                      className={`w-full border-b border-slate-100 p-4 text-left transition hover:bg-slate-50 ${
                        active ? 'bg-blue-50' : 'bg-white'
                      }`}
                    >
                      <div className="flex items-start justify-between gap-2">
                        <div className="flex min-w-0 items-center gap-3">
                          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-700">
                            <UserRound size={19} />
                          </div>
                          <div className="min-w-0">
                            <p className="truncate text-sm font-bold text-slate-800">
                              {conversation.customer?.name || 'Customer'}
                            </p>
                            <p className="truncate text-xs text-slate-500">
                              {conversation.customer?.email || ''}
                            </p>
                          </div>
                        </div>

                        {Number(conversation.unread_count) > 0 && (
                          <span className="flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 px-2 text-xs font-bold text-white">
                            {conversation.unread_count}
                          </span>
                        )}
                      </div>

                      <p className="mt-3 truncate text-xs text-slate-500">
                        {lastMessage?.body || 'No messages yet'}
                      </p>
                    </button>
                  )
                })
              )}
            </div>
          </aside>

          <div className="flex min-h-[520px] min-w-0 flex-col">
            {selectedConversation ? (
              <>
                <div className="border-b border-slate-200 p-4">
                  <h2 className="font-bold text-slate-800">
                    {selectedConversation.customer?.name || 'Customer'}
                  </h2>
                  <p className="mt-1 text-xs text-slate-500">
                    {selectedConversation.customer?.email || ''}
                  </p>
                </div>

                <div className="min-h-64 flex-1 overflow-y-auto bg-slate-50">
                  {renderMessages()}
                </div>

                <form onSubmit={handleSend} className="border-t border-slate-200 bg-white p-4">
                  <div className="flex items-end gap-2">
                    <textarea
                      value={draft}
                      onChange={(event) => setDraft(event.target.value)}
                      maxLength={5000}
                      rows={2}
                      placeholder="Write a reply..."
                      className="min-h-12 flex-1 resize-y rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-100"
                    />
                    <button
                      type="submit"
                      disabled={!draft.trim() || sending || threadLoading}
                      className="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                      {sending ? (
                        <LoaderCircle size={17} className="animate-spin" />
                      ) : (
                        <Send size={17} />
                      )}
                      <span className="hidden sm:inline">Reply</span>
                    </button>
                  </div>
                  <p className="mt-2 text-right text-xs text-slate-400">
                    {draft.length}/5000
                  </p>
                </form>
              </>
            ) : (
              <div className="flex flex-1 flex-col items-center justify-center p-8 text-center">
                <MessageSquare size={42} className="mb-4 text-slate-300" />
                <h2 className="font-bold text-slate-700">
                  Select a conversation
                </h2>
                <p className="mt-1 text-sm text-slate-500">
                  Choose a customer from the list to view and reply.
                </p>
              </div>
            )}
          </div>
        </div>
      ) : (
        <div className="flex min-h-[520px] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div className="flex items-center gap-3 border-b border-slate-200 p-4">
            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-blue-100 text-blue-700">
              <Mail size={19} />
            </div>
            <div>
              <h2 className="font-bold text-slate-800">Admin Support</h2>
              <p className="text-xs text-slate-500">
                Your private conversation with Admin
              </p>
            </div>
          </div>

          <div className="min-h-64 flex-1 overflow-y-auto bg-slate-50">
            {loading ? (
              <div className="flex items-center justify-center gap-2 p-10 text-sm text-slate-500">
                <LoaderCircle size={18} className="animate-spin" />
                Loading messages...
              </div>
            ) : (
              renderMessages()
            )}
          </div>

          <form onSubmit={handleSend} className="border-t border-slate-200 bg-white p-4">
            <div className="flex items-end gap-2">
              <textarea
                value={draft}
                onChange={(event) => setDraft(event.target.value)}
                maxLength={5000}
                rows={2}
                placeholder="Write a message to Admin..."
                className="min-h-12 flex-1 resize-y rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-100"
              />
              <button
                type="submit"
                disabled={!draft.trim() || sending}
                className="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
              >
                {sending ? (
                  <LoaderCircle size={17} className="animate-spin" />
                ) : (
                  <Send size={17} />
                )}
                <span className="hidden sm:inline">Send</span>
              </button>
            </div>
            <p className="mt-2 text-right text-xs text-slate-400">
              {draft.length}/5000
            </p>
          </form>
        </div>
      )}
    </section>
  )
}