import React from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import { ArrowRightIcon, ChatBubbleLeftRightIcon, DocumentTextIcon, PlayCircleIcon, RectangleGroupIcon, UsersIcon } from '@heroicons/react/24/outline';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

function StatCard({ label, value, href, icon: Icon, accent }) {
  const card = (
    <div className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300">
      <div className="flex items-center justify-between gap-3">
        <div>
          <p className="text-xs font-bold uppercase tracking-wide text-slate-500">{label}</p>
          <p className="mt-2 text-3xl font-black text-slate-950">{value}</p>
        </div>
        <div className={`grid h-11 w-11 place-items-center rounded-lg ${accent}`}>
          <Icon className="h-5 w-5" />
        </div>
      </div>
    </div>
  );

  if (!href) return card;
  return <Link href={href} className="block">{card}</Link>;
}

function ListPanel({ title, href, children }) {
  return (
    <section className="rounded-lg border border-slate-200 bg-white shadow-sm">
      <div className="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
        <h2 className="text-sm font-bold text-slate-900">{title}</h2>
        {href && (
          <Link href={href} className="inline-flex items-center gap-1 text-xs font-bold text-cyan-700 hover:text-cyan-900">
            View
            <ArrowRightIcon className="h-3.5 w-3.5" />
          </Link>
        )}
      </div>
      <div className="p-4">{children}</div>
    </section>
  );
}

function EmptyState({ label }) {
  return <p className="rounded-lg bg-slate-50 px-3 py-6 text-center text-sm text-slate-500">{label}</p>;
}

export default function Dashboard({ stats, tenantSummary, recentFlows, recentContacts, recentConversations }) {
  const { props } = usePage();
  const messageLimit = tenantSummary?.messageLimit || 0;
  const usagePercent = tenantSummary?.usagePercent || 0;

  return (
    <AppLayout
      title="Dashboard"
      subtitle="Command center for your tenant"
      actions={
        <div className="flex flex-wrap gap-2">
          {can(props, 'flows.manage') && (
            <Link href="/flows" className="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-3 py-2 text-sm font-bold text-white hover:bg-slate-800">
              <PlayCircleIcon className="h-4 w-4" />
              New Flow
            </Link>
          )}
          {can(props, 'settings.view') && (
            <Link href="/settings" className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">
              Workspace Settings
            </Link>
          )}
        </div>
      }
    >
      <Head title="Dashboard" />

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
        <StatCard label="Flows" value={stats?.flows ?? 0} href="/flows" icon={RectangleGroupIcon} accent="bg-cyan-100 text-cyan-700" />
        <StatCard label="Contacts" value={stats?.contacts ?? 0} href="/contacts" icon={UsersIcon} accent="bg-emerald-100 text-emerald-700" />
        <StatCard label="Templates" value={stats?.templates ?? 0} href="/templates" icon={DocumentTextIcon} accent="bg-amber-100 text-amber-700" />
        <StatCard label="Open Inbox" value={stats?.openConversations ?? 0} href="/inbox" icon={ChatBubbleLeftRightIcon} accent="bg-rose-100 text-rose-700" />
        <StatCard label="Running" value={stats?.runningExecutions ?? 0} href="/flow-builder" icon={PlayCircleIcon} accent="bg-violet-100 text-violet-700" />
      </div>

      <div className="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
        <div className="grid gap-5 lg:grid-cols-2">
          <ListPanel title="Recent Flows" href="/flows">
            <div className="space-y-2">
              {(recentFlows || []).map((flow) => (
                <div key={flow.id} className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                  <div className="min-w-0">
                    <p className="truncate font-semibold text-slate-900">{flow.name}</p>
                    <p className="text-xs text-slate-500">{flow.is_active ? 'Active' : 'Inactive'} - {flow.updated_at || '-'}</p>
                  </div>
                  <Link href={`/flows/${flow.id}/builder`} className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100">
                    Edit
                  </Link>
                </div>
              ))}
              {(!recentFlows || recentFlows.length === 0) && <EmptyState label="No flows created yet." />}
            </div>
          </ListPanel>

          <ListPanel title="Recent Contacts" href="/contacts">
            <div className="space-y-2">
              {(recentContacts || []).map((contact) => (
                <div key={contact.id} className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                  <p className="font-semibold text-slate-900">{contact.name || 'Unnamed Contact'}</p>
                  <p className="text-xs text-slate-500">{contact.phone}</p>
                </div>
              ))}
              {(!recentContacts || recentContacts.length === 0) && <EmptyState label="No contacts yet." />}
            </div>
          </ListPanel>

          <div className="lg:col-span-2">
            <ListPanel title="Recent Conversations" href="/inbox">
              <div className="grid gap-2 md:grid-cols-2">
                {(recentConversations || []).map((conversation) => (
                  <Link key={conversation.id} href={`/inbox?conversation=${conversation.id}`} className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-3 transition hover:border-cyan-300 hover:bg-white">
                    <div className="flex items-center justify-between gap-2">
                      <p className="truncate font-semibold text-slate-900">{conversation.name || conversation.phone}</p>
                      <span className="rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-slate-600 ring-1 ring-slate-200">{conversation.status}</span>
                    </div>
                    <p className="mt-1 truncate text-xs text-slate-500">{conversation.last_message_preview || 'No messages yet'}</p>
                  </Link>
                ))}
                {(!recentConversations || recentConversations.length === 0) && <EmptyState label="No inbox activity yet." />}
              </div>
            </ListPanel>
          </div>
        </div>

        <aside className="space-y-5">
          <section className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <div className="flex items-start justify-between gap-3">
              <div>
                <div className="text-xs font-bold uppercase tracking-wide text-slate-500">Plan</div>
                <div className="mt-1 text-2xl font-black capitalize text-slate-950">{tenantSummary?.plan || 'starter'}</div>
              </div>
              <span className="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold capitalize text-emerald-700">{tenantSummary?.status || 'trial'}</span>
            </div>
            <div className="mt-5">
              <div className="mb-2 flex items-center justify-between text-sm">
                <span className="font-semibold text-slate-700">Messages</span>
                <span className="text-slate-500">{tenantSummary?.messagesUsed || 0} / {messageLimit || 'unlimited'}</span>
              </div>
              <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                <div className="h-full rounded-full bg-cyan-500" style={{ width: `${usagePercent}%` }} />
              </div>
            </div>
            {tenantSummary?.trialEndsAt && (
              <div className="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-800">
                Trial ends {tenantSummary.trialEndsAt}
              </div>
            )}
          </section>
        </aside>
      </div>
    </AppLayout>
  );
}
