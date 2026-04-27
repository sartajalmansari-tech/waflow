import React, { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';

function classNames(...classes) {
  return classes.filter(Boolean).join(' ');
}

export default function AppLayout({ title, subtitle, actions, children }) {
  const { url, props } = usePage();
  const tenant = props.tenant;
  const tenants = props.tenants || [];
  const counts = props.counts || {};

  const [sidebarOpen, setSidebarOpen] = useState(true);

  const menu = useMemo(
    () => [
      { href: '/dashboard', label: 'Dashboard' },
      { href: '/flows', label: 'Flows' },
      { href: '/flow-builder', label: 'Flow Builder' },
      { href: '/contacts', label: 'Contacts CRM' },
      { href: '/templates', label: 'Template Manager' },
      { href: '/inbox', label: 'Live Inbox' },
      { href: '/tenants', label: 'Tenants' },
    ],
    []
  );

  const switchTenant = (tenantId) => {
    router.post(`/tenants/${tenantId}/switch`, {}, { preserveScroll: true });
  };

  return (
    <div className="min-h-screen bg-slate-100 text-slate-900">
      <div className="relative flex min-h-screen">
        <aside
          className={classNames(
            'border-r border-slate-200 bg-slate-950 text-slate-100 transition-all duration-300',
            sidebarOpen ? 'w-72' : 'w-20'
          )}
        >
          <div className="px-4 py-5">
            <div className="flex items-center justify-between">
              <div
                className={classNames(
                  'font-semibold tracking-tight transition-opacity',
                  sidebarOpen ? 'opacity-100' : 'opacity-0'
                )}
              >
                WaFlow Cloud
              </div>
              <button
                type="button"
                onClick={() => setSidebarOpen((prev) => !prev)}
                className="rounded-md border border-slate-700 px-2 py-1 text-xs text-slate-300 hover:bg-slate-800"
              >
                {sidebarOpen ? 'Collapse' : 'Menu'}
              </button>
            </div>
            <p
              className={classNames(
                'mt-2 text-xs text-slate-400 transition-opacity',
                sidebarOpen ? 'opacity-100' : 'opacity-0'
              )}
            >
              SaaS workflow automation
            </p>
          </div>

          <nav className="space-y-1 px-3 py-2">
            {menu.map((item) => {
              const active = url.startsWith(item.href);

              return (
                <Link
                  key={item.href}
                  href={item.href}
                  className={classNames(
                    'block rounded-xl px-3 py-2 text-sm transition',
                    active
                      ? 'bg-sky-500/20 text-sky-200 ring-1 ring-sky-400/40'
                      : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                  )}
                >
                  {sidebarOpen ? item.label : item.label.charAt(0)}
                </Link>
              );
            })}
          </nav>

          {sidebarOpen && (
            <div className="mx-3 mt-4 rounded-xl border border-slate-800 bg-slate-900/80 p-3 text-xs">
              <div className="mb-2 font-semibold text-slate-200">Snapshot</div>
              <div className="space-y-1 text-slate-400">
                <div>Flows: {counts.flows ?? 0}</div>
                <div>Contacts: {counts.contacts ?? 0}</div>
                <div>Templates: {counts.templates ?? 0}</div>
                <div>Open Inbox: {counts.openConversations ?? 0}</div>
              </div>
            </div>
          )}
        </aside>

        <div className="flex min-h-screen min-w-0 flex-1 flex-col">
          <header className="border-b border-slate-200 bg-white/90 px-6 py-4 backdrop-blur">
            <div className="flex flex-wrap items-center justify-between gap-4">
              <div>
                <h1 className="text-xl font-bold tracking-tight text-slate-900">
                  {title || 'Dashboard'}
                </h1>
                {subtitle && <p className="text-sm text-slate-500">{subtitle}</p>}
              </div>

              <div className="flex items-center gap-3">
                <div className="text-right">
                  <div className="text-xs uppercase tracking-wide text-slate-400">
                    Active Tenant
                  </div>
                  <div className="text-sm font-semibold text-slate-800">
                    {tenant?.name || 'No Tenant'}
                  </div>
                </div>

                <select
                  value={tenant?.id || ''}
                  onChange={(event) => switchTenant(event.target.value)}
                  className="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-sky-400 focus:outline-none"
                >
                  {tenants.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            {actions && <div className="mt-3">{actions}</div>}
          </header>

          <main className="min-w-0 flex-1 overflow-auto p-6">{children}</main>

          <footer className="border-t border-slate-200 bg-white px-6 py-3 text-xs text-slate-500">
            Built for multi-tenant WhatsApp SaaS operations.
          </footer>
        </div>
      </div>
    </div>
  );
}
