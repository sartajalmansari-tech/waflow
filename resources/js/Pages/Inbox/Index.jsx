import React, { useEffect, useMemo } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import {
  CheckIcon,
  ClockIcon,
  ExclamationTriangleIcon,
  PaperAirplaneIcon,
} from '@heroicons/react/24/solid';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

export default function InboxIndex({
  conversations,
  selectedConversationId,
  messages,
  channels,
}) {
  const { props } = usePage();
  const canManage = can(props, 'inbox.manage');

  const selectedConversation = useMemo(
    () =>
      (conversations || []).find((conversation) => conversation.id === selectedConversationId) ||
      null,
    [conversations, selectedConversationId]
  );

  useEffect(() => {
    const timer = setInterval(() => {
      router.reload({
        only: ['conversations', 'messages', 'selectedConversationId'],
        preserveState: true,
        preserveScroll: true,
      });
    }, 12000);

    return () => clearInterval(timer);
  }, []);

  const startForm = useForm({
    phone: '',
    name: '',
    whatsapp_channel_id: '',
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

  const formatStatus = (status) => {
    const normalized = String(status || '').toLowerCase();
    if (normalized === 'read') return 'Read';
    if (normalized === 'delivered') return 'Delivered';
    if (normalized === 'sent') return 'Sent';
    if (normalized === 'queued') return 'Queued';
    if (normalized === 'failed') return 'Failed';
    if (normalized === 'received') return 'Received';
    return normalized ? normalized[0].toUpperCase() + normalized.slice(1) : 'Unknown';
  };

  const statusIcon = (message) => {
    if (message.direction !== 'outbound') return null;

    const status = String(message.delivery_status || '').toLowerCase();
    if (status === 'queued') {
      return <ClockIcon className="h-3.5 w-3.5 text-slate-400" />;
    }
    if (status === 'failed') {
      return <ExclamationTriangleIcon className="h-3.5 w-3.5 text-rose-500" />;
    }
    if (status === 'sent') {
      return <CheckIcon className="h-3.5 w-3.5 text-slate-500" />;
    }
    if (status === 'delivered') {
      return (
        <span className="flex -space-x-1">
          <CheckIcon className="h-3.5 w-3.5 text-slate-500" />
          <CheckIcon className="h-3.5 w-3.5 text-slate-500" />
        </span>
      );
    }
    if (status === 'read') {
      return (
        <span className="flex -space-x-1">
          <CheckIcon className="h-3.5 w-3.5 text-sky-600" />
          <CheckIcon className="h-3.5 w-3.5 text-sky-600" />
        </span>
      );
    }

    return null;
  };

  return (
    <AppLayout title="Live Chat Inbox" subtitle="WhatsApp-style inbox with flow + agent messages">
      <Head title="Live Inbox" />

      <div className="grid gap-5 xl:grid-cols-[360px_minmax(0,1fr)]">
        <section className="space-y-4">
          {canManage && (
          <div className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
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
              <select
                value={startForm.data.whatsapp_channel_id}
                onChange={(event) => startForm.setData('whatsapp_channel_id', event.target.value)}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              >
                <option value="">Default channel</option>
                {(channels || []).map((channel) => (
                  <option key={channel.id} value={channel.id}>
                    {channel.name} ({channel.channel_key}){channel.is_default ? ' [default]' : ''}
                  </option>
                ))}
              </select>
              <button
                type="submit"
                className="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white"
              >
                Create
              </button>
            </form>
          </div>
          )}

          <div className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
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
                    <p className="truncate font-medium text-slate-800">
                      {conversation.contact?.name || conversation.phone}
                    </p>
                    <div className="flex items-center gap-1.5">
                      {(conversation.unread_count || 0) > 0 && (
                        <span className="rounded-full bg-emerald-500 px-2 py-0.5 text-[11px] font-bold text-white">
                          {conversation.unread_count}
                        </span>
                      )}
                      <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                        {conversation.status}
                      </span>
                    </div>
                  </div>
                  <p className="text-xs text-slate-500">{conversation.phone}</p>
                  <p className="text-[11px] text-slate-500">
                    {conversation.whatsapp_channel
                      ? `${conversation.whatsapp_channel.name} (${conversation.whatsapp_channel.channel_key})`
                      : 'Default channel'}
                  </p>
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

        <section className="flex min-h-[680px] flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 bg-white px-4 py-3">
            <div className="flex items-center justify-between gap-3">
              <div className="min-w-0">
                <h2 className="text-sm font-semibold text-slate-800">
                  {selectedConversation
                    ? selectedConversation.contact?.name || selectedConversation.phone
                    : 'Select conversation'}
                </h2>
                <p className="truncate text-xs text-slate-500">
                  {selectedConversation?.phone || 'No active conversation'}
                </p>
                <p className="truncate text-[11px] text-slate-500">
                  {selectedConversation?.whatsapp_channel
                    ? `${selectedConversation.whatsapp_channel.name} (${selectedConversation.whatsapp_channel.channel_key})`
                    : 'Default channel'}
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
                  <button
                    type="button"
                    onClick={() => updateStatus('pending')}
                    className="rounded-md border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-700"
                  >
                    Pending
                  </button>
                </div>
              )}
            </div>
          </div>

          <div className="flex-1 space-y-2 overflow-auto bg-[linear-gradient(180deg,#eef6f1_0%,#f7faf9_100%)] p-4">
            {(messages || []).map((message) => (
              <div
                key={message.id}
                className={`max-w-[82%] rounded-lg px-3 py-2 text-sm shadow-sm ${
                  message.direction === 'outbound'
                    ? 'ml-auto bg-emerald-100 text-slate-800 ring-1 ring-emerald-200'
                    : 'bg-white text-slate-700 ring-1 ring-slate-200'
                }`}
              >
                <p>{message.body || '-'}</p>
                <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                  <span>{message.created_at}</span>
                  {message.direction === 'outbound' && (
                    <>
                      {statusIcon(message)}
                      {message.delivery_status && <span>{formatStatus(message.delivery_status)}</span>}
                    </>
                  )}
                  {message.source === 'flow' && (
                    <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-600">
                      Flow {message.node_type || 'node'}
                    </span>
                  )}
                  {message.template_name && (
                    <span className="rounded bg-violet-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-violet-700">
                      Template {message.template_name}
                    </span>
                  )}
                </div>
                {message.delivery_error && (
                  <p className="mt-1 text-[11px] text-rose-600">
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
                className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
              >
                <PaperAirplaneIcon className="h-4 w-4" />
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
