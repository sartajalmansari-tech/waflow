import React, { useMemo } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

export default function InboxIndex({
  conversations,
  selectedConversationId,
  messages,
}) {
  const { props } = usePage();
  const canManage = can(props, 'inbox.manage');

  const selectedConversation = useMemo(
    () =>
      (conversations || []).find((conversation) => conversation.id === selectedConversationId) ||
      null,
    [conversations, selectedConversationId]
  );

  const startForm = useForm({
    phone: '',
    name: '',
  });

  const messageForm = useForm({
    body: '',
  });

  const startConversation = (event) => {
    event.preventDefault();
    startForm.post('/inbox/conversations', {
      preserveScroll: true,
      onSuccess: () => startForm.reset(),
    });
  };

  const sendMessage = (event) => {
    event.preventDefault();
    if (!selectedConversation) return;
    messageForm.post(`/inbox/conversations/${selectedConversation.id}/messages`, {
      preserveScroll: true,
      onSuccess: () => messageForm.reset('body'),
    });
  };

  const updateStatus = (status) => {
    if (!selectedConversation) return;
    router.patch(
      `/inbox/conversations/${selectedConversation.id}/status`,
      { status },
      { preserveScroll: true }
    );
  };

  return (
    <AppLayout title="Live Chat Inbox" subtitle="Real-time WhatsApp conversation workspace">
      <Head title="Live Inbox" />

      <div className="grid gap-5 xl:grid-cols-[360px_minmax(0,1fr)]">
        <section className="space-y-4">
          {canManage && (
          <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">
              Start Conversation
            </h2>
            <form onSubmit={startConversation} className="space-y-2">
              <input
                value={startForm.data.phone}
                onChange={(event) => startForm.setData('phone', event.target.value)}
                placeholder="Phone"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <input
                value={startForm.data.name}
                onChange={(event) => startForm.setData('name', event.target.value)}
                placeholder="Name (optional)"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <button
                type="submit"
                className="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white"
              >
                Create
              </button>
            </form>
          </div>
          )}

          <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">
              Conversations
            </div>
            <div className="max-h-[620px] overflow-auto">
              {(conversations || []).map((conversation) => (
                <Link
                  key={conversation.id}
                  href={`/inbox?conversation=${conversation.id}`}
                  className={`block border-b border-slate-100 px-4 py-3 transition hover:bg-slate-50 ${
                    selectedConversationId === conversation.id ? 'bg-sky-50' : ''
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <p className="font-medium text-slate-800">
                      {conversation.contact?.name || conversation.phone}
                    </p>
                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                      {conversation.status}
                    </span>
                  </div>
                  <p className="text-xs text-slate-500">{conversation.phone}</p>
                  <p className="mt-1 truncate text-xs text-slate-500">
                    {conversation.last_message_preview || 'No messages yet'}
                  </p>
                </Link>
              ))}
              {(!conversations || conversations.length === 0) && (
                <p className="px-4 py-8 text-center text-sm text-slate-500">
                  Inbox is empty.
                </p>
              )}
            </div>
          </div>
        </section>

        <section className="flex min-h-[640px] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 px-4 py-3">
            <div className="flex items-center justify-between gap-3">
              <div>
                <h2 className="text-sm font-semibold text-slate-800">
                  {selectedConversation
                    ? selectedConversation.contact?.name || selectedConversation.phone
                    : 'Select conversation'}
                </h2>
                <p className="text-xs text-slate-500">
                  {selectedConversation?.phone || 'No active conversation'}
                </p>
              </div>
              {selectedConversation && canManage && (
                <div className="flex gap-2">
                  <button
                    type="button"
                    onClick={() => updateStatus('open')}
                    className="rounded-md border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700"
                  >
                    Open
                  </button>
                  <button
                    type="button"
                    onClick={() => updateStatus('closed')}
                    className="rounded-md border border-slate-300 bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700"
                  >
                    Close
                  </button>
                </div>
              )}
            </div>
          </div>

          <div className="flex-1 space-y-2 overflow-auto bg-slate-50 p-4">
            {(messages || []).map((message) => (
              <div
                key={message.id}
                className={`max-w-[80%] rounded-xl px-3 py-2 text-sm ${
                  message.direction === 'outbound'
                    ? 'ml-auto bg-slate-900 text-white'
                    : 'bg-white text-slate-700 ring-1 ring-slate-200'
                }`}
              >
                <p>{message.body || '-'}</p>
                <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] opacity-70">
                  <span>{message.created_at}</span>
                  {message.direction === 'outbound' && message.delivery_status && (
                    <span>{message.delivery_status}</span>
                  )}
                </div>
                {message.delivery_error && (
                  <p className="mt-1 text-[11px] text-rose-200">
                    {message.delivery_error}
                  </p>
                )}
              </div>
            ))}
            {(!messages || messages.length === 0) && (
              <p className="text-sm text-slate-500">No messages in this conversation.</p>
            )}
          </div>

          {canManage && (
          <form
            onSubmit={sendMessage}
            className="border-t border-slate-200 bg-white p-4"
          >
            <div className="flex gap-2">
              <input
                value={messageForm.data.body}
                onChange={(event) => messageForm.setData('body', event.target.value)}
                placeholder="Type message..."
                disabled={!selectedConversation}
                className="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
              />
              <button
                type="submit"
                disabled={!selectedConversation || messageForm.processing}
                className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
              >
                Send
              </button>
            </div>
          </form>
          )}
        </section>
      </div>
    </AppLayout>
  );
}
