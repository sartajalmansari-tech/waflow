import React from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';

function StatCard({ label, value, href }) {
  const card = (
    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <p className="text-xs uppercase tracking-wide text-slate-500">{label}</p>
      <p className="mt-2 text-3xl font-bold text-slate-900">{value}</p>
    </div>
  );

  if (!href) return card;

  return (
    <Link href={href} className="block transition hover:-translate-y-0.5 hover:shadow-md">
      {card}
    </Link>
  );
}

export default function Dashboard({ stats, recentFlows, recentContacts }) {
  return (
    <AppLayout title="Dashboard" subtitle="Command center for your tenant">
      <Head title="Dashboard" />

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Total Flows" value={stats?.flows ?? 0} href="/flows" />
        <StatCard label="Contacts" value={stats?.contacts ?? 0} href="/contacts" />
        <StatCard
          label="Templates"
          value={stats?.templates ?? 0}
          href="/templates"
        />
        <StatCard
          label="Open Conversations"
          value={stats?.openConversations ?? 0}
          href="/inbox"
        />
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-2">
        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <h2 className="text-lg font-semibold text-slate-900">Recent Flows</h2>
            <Link href="/flows" className="text-sm font-medium text-sky-700 hover:text-sky-800">
              View all
            </Link>
          </div>
          <div className="space-y-2">
            {(recentFlows || []).map((flow) => (
              <div
                key={flow.id}
                className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3 py-2"
              >
                <div>
                  <p className="font-medium text-slate-800">{flow.name}</p>
                  <p className="text-xs text-slate-500">
                    {flow.is_active ? 'Active' : 'Inactive'}
                  </p>
                </div>
                <Link
                  href={`/flows/${flow.id}/builder`}
                  className="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                >
                  Edit
                </Link>
              </div>
            ))}
            {(!recentFlows || recentFlows.length === 0) && (
              <p className="text-sm text-slate-500">No flows created yet.</p>
            )}
          </div>
        </section>

        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-3 flex items-center justify-between">
            <h2 className="text-lg font-semibold text-slate-900">Recent Contacts</h2>
            <Link
              href="/contacts"
              className="text-sm font-medium text-sky-700 hover:text-sky-800"
            >
              View all
            </Link>
          </div>
          <div className="space-y-2">
            {(recentContacts || []).map((contact) => (
              <div
                key={contact.id}
                className="rounded-xl border border-slate-100 bg-slate-50 px-3 py-2"
              >
                <p className="font-medium text-slate-800">
                  {contact.name || 'Unnamed Contact'}
                </p>
                <p className="text-xs text-slate-500">{contact.phone}</p>
              </div>
            ))}
            {(!recentContacts || recentContacts.length === 0) && (
              <p className="text-sm text-slate-500">No contacts yet.</p>
            )}
          </div>
        </section>
      </div>
    </AppLayout>
  );
}
