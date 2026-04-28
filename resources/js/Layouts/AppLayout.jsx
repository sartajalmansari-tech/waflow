import React, { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
  ArrowLeftOnRectangleIcon,
  ArrowsRightLeftIcon,
  Bars3Icon,
  BuildingOffice2Icon,
  ChatBubbleLeftRightIcon,
  ChevronUpDownIcon,
  Cog6ToothIcon,
  DocumentTextIcon,
  InboxIcon,
  RectangleGroupIcon,
  Squares2X2Icon,
  UserGroupIcon,
  UsersIcon,
  XMarkIcon,
} from '@heroicons/react/24/outline';

function classNames(...classes) {
  return classes.filter(Boolean).join(' ');
}

function initials(name) {
  return (name || 'WF')
    .split(' ')
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase();
}

const NAVIGATION = [
  {
    label: 'Operate',
    items: [
      { href: '/dashboard', label: 'Dashboard', icon: Squares2X2Icon, permission: 'dashboard.view' },
      { href: '/flows', label: 'Flows', icon: ArrowsRightLeftIcon, permission: 'flows.view' },
      { href: '/events', label: 'Events', icon: ChatBubbleLeftRightIcon, permission: 'flows.view' },
      { href: '/flow-builder', label: 'Builder', icon: RectangleGroupIcon, permission: 'flows.view' },
      { href: '/contacts', label: 'Contacts', icon: UsersIcon, permission: 'contacts.view' },
      { href: '/templates', label: 'Templates', icon: DocumentTextIcon, permission: 'templates.view' },
      { href: '/inbox', label: 'Inbox', icon: InboxIcon, permission: 'inbox.view' },
    ],
  },
  {
    label: 'Admin',
    items: [
      { href: '/team', label: 'Team', icon: UserGroupIcon, permission: 'team.view' },
      { href: '/settings', label: 'Settings', icon: Cog6ToothIcon, permission: 'settings.view' },
      { href: '/tenants', label: 'Tenants', icon: BuildingOffice2Icon, permission: 'tenants.manage' },
    ],
  },
];

function SidebarContent({ can, counts, collapsed, currentUrl, onNavigate }) {
  return (
    <div className="flex h-full flex-col">
      <div className="border-b border-slate-800 px-4 py-4">
        <Link href="/dashboard" onClick={onNavigate} className="flex items-center gap-3">
          <div className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-cyan-400 text-sm font-black text-slate-950">
            WF
          </div>
          {!collapsed && (
            <div className="min-w-0">
              <div className="truncate text-sm font-bold text-white">WaFlow Cloud</div>
              <div className="truncate text-xs text-slate-400">WhatsApp SaaS OS</div>
            </div>
          )}
        </Link>
      </div>

      <nav className="flex-1 overflow-y-auto px-3 py-4">
        {NAVIGATION.map((section) => {
          const visibleItems = section.items.filter((item) => can(item.permission));
          if (visibleItems.length === 0) return null;

          return (
            <div key={section.label} className="mb-5">
              {!collapsed && (
                <div className="mb-2 px-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                  {section.label}
                </div>
              )}
              <div className="space-y-1">
                {visibleItems.map((item) => {
                  const active =
                    currentUrl === item.href ||
                    (item.href !== '/dashboard' && currentUrl.startsWith(item.href));
                  const Icon = item.icon;

                  return (
                    <Link
                      key={item.href}
                      href={item.href}
                      title={collapsed ? item.label : undefined}
                      onClick={onNavigate}
                      className={classNames(
                        'group flex h-10 items-center rounded-lg px-2 text-sm font-medium transition',
                        collapsed ? 'justify-center' : 'gap-3',
                        active
                          ? 'bg-cyan-400 text-slate-950 shadow-sm shadow-cyan-950/20'
                          : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                      )}
                    >
                      <Icon className="h-5 w-5 shrink-0" />
                      {!collapsed && <span className="truncate">{item.label}</span>}
                    </Link>
                  );
                })}
              </div>
            </div>
          );
        })}
      </nav>

      {!collapsed && (
        <div className="border-t border-slate-800 p-3">
          <div className="rounded-lg border border-slate-800 bg-slate-900 p-3">
            <div className="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-400">
              Tenant Snapshot
            </div>
            <div className="grid grid-cols-2 gap-2 text-xs">
              <div className="rounded-md bg-slate-950 p-2">
                <div className="text-slate-500">Flows</div>
                <div className="mt-1 font-bold text-white">{counts.flows ?? 0}</div>
              </div>
              <div className="rounded-md bg-slate-950 p-2">
                <div className="text-slate-500">Contacts</div>
                <div className="mt-1 font-bold text-white">{counts.contacts ?? 0}</div>
              </div>
              <div className="rounded-md bg-slate-950 p-2">
                <div className="text-slate-500">Templates</div>
                <div className="mt-1 font-bold text-white">{counts.templates ?? 0}</div>
              </div>
              <div className="rounded-md bg-slate-950 p-2">
                <div className="text-slate-500">Inbox</div>
                <div className="mt-1 font-bold text-white">
                  {counts.openConversations ?? 0}
                </div>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

export default function AppLayout({ title, subtitle, actions, children }) {
  const { url, props } = usePage();
  const tenant = props.tenant;
  const tenants = props.tenants || [];
  const counts = props.counts || {};
  const auth = props.auth || {};
  const flash = props.flash || {};
  const errors = props.errors || {};
  const permissions = auth.permissions || [];

  const [sidebarCollapsed, setSidebarCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);

  const can = (permission) => permissions.includes('*') || permissions.includes(permission);

  const tenantOptions = useMemo(
    () => tenants.map((item) => ({ ...item, label: item.name || `Tenant ${item.id}` })),
    [tenants]
  );

  const switchTenant = (tenantId) => {
    if (!tenantId) return;
    router.post(`/tenants/${tenantId}/switch`, {}, { preserveScroll: true });
  };

  const logout = () => {
    router.post('/logout');
  };

  const hasErrors = Object.keys(errors).length > 0;
  const firstError = hasErrors ? Object.values(errors)[0] : null;

  return (
    <div className="min-h-screen bg-slate-100 text-slate-950">
      {mobileOpen && (
        <div className="fixed inset-0 z-40 lg:hidden">
          <button
            type="button"
            aria-label="Close menu"
            className="absolute inset-0 bg-slate-950/55"
            onClick={() => setMobileOpen(false)}
          />
          <aside className="relative z-10 h-full w-72 bg-slate-950 text-slate-100 shadow-2xl">
            <div className="absolute right-3 top-3">
              <button
                type="button"
                onClick={() => setMobileOpen(false)}
                className="grid h-9 w-9 place-items-center rounded-lg border border-slate-800 text-slate-300 hover:bg-slate-800"
              >
                <XMarkIcon className="h-5 w-5" />
              </button>
            </div>
            <SidebarContent
              can={can}
              counts={counts}
              collapsed={false}
              currentUrl={url}
              onNavigate={() => setMobileOpen(false)}
            />
          </aside>
        </div>
      )}

      <div className="flex min-h-screen">
        <aside
          className={classNames(
            'sticky top-0 hidden h-screen shrink-0 bg-slate-950 text-slate-100 lg:block',
            sidebarCollapsed ? 'w-20' : 'w-72'
          )}
        >
          <SidebarContent
            can={can}
            counts={counts}
            collapsed={sidebarCollapsed}
            currentUrl={url}
          />
        </aside>

        <div className="flex min-w-0 flex-1 flex-col">
          <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
            <div className="flex min-h-16 items-center gap-3 px-4 sm:px-6">
              <button
                type="button"
                onClick={() => setMobileOpen(true)}
                className="grid h-10 w-10 place-items-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 lg:hidden"
              >
                <Bars3Icon className="h-5 w-5" />
              </button>

              <button
                type="button"
                onClick={() => setSidebarCollapsed((value) => !value)}
                className="hidden h-10 w-10 place-items-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 lg:grid"
                title="Toggle menu"
              >
                <Bars3Icon className="h-5 w-5" />
              </button>

              <div className="min-w-0 flex-1">
                <h1 className="truncate text-lg font-bold tracking-tight text-slate-950 sm:text-xl">
                  {title || 'Dashboard'}
                </h1>
                {subtitle && (
                  <p className="truncate text-xs text-slate-500 sm:text-sm">{subtitle}</p>
                )}
              </div>

              <div className="hidden items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 md:flex">
                <ChatBubbleLeftRightIcon className="h-5 w-5 text-emerald-600" />
                <div className="leading-tight">
                  <div className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                    Open Inbox
                  </div>
                  <div className="text-sm font-bold text-slate-900">
                    {counts.openConversations ?? 0}
                  </div>
                </div>
              </div>

              <div className="flex min-w-0 items-center gap-2 rounded-lg border border-slate-200 bg-white px-2 py-1.5">
                <div className="hidden h-9 w-9 shrink-0 place-items-center rounded-md bg-slate-900 text-xs font-bold text-white sm:grid">
                  {initials(tenant?.name)}
                </div>
                <div className="hidden min-w-0 leading-tight sm:block">
                  <div className="max-w-40 truncate text-sm font-bold text-slate-900">
                    {tenant?.name || 'No Tenant'}
                  </div>
                  <div className="truncate text-[11px] capitalize text-slate-500">
                    {(tenant?.plan || 'starter').replace('_', ' ')} - {tenant?.status || 'trial'}
                  </div>
                </div>
                <div className="relative">
                  <select
                    value={tenant?.id || ''}
                    onChange={(event) => switchTenant(event.target.value)}
                    disabled={tenantOptions.length <= 1}
                    className="h-9 max-w-36 appearance-none rounded-md border border-slate-200 bg-white py-1 pl-2 pr-8 text-sm font-medium text-slate-700 outline-none focus:border-cyan-500 disabled:bg-slate-100 sm:max-w-44"
                  >
                    {tenantOptions.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.label}
                      </option>
                    ))}
                  </select>
                  <ChevronUpDownIcon className="pointer-events-none absolute right-2 top-2.5 h-4 w-4 text-slate-400" />
                </div>
              </div>

              <button
                type="button"
                onClick={logout}
                className="grid h-10 w-10 place-items-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50"
                title="Logout"
              >
                <ArrowLeftOnRectangleIcon className="h-5 w-5" />
              </button>
            </div>

            {(actions || hasErrors || flash.success || flash.api_key) && (
              <div className="space-y-3 border-t border-slate-100 px-4 py-3 sm:px-6">
                {hasErrors && (
                  <div className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700">
                    {firstError}
                  </div>
                )}
                {flash.success && (
                  <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-700">
                    {flash.success}
                  </div>
                )}
                {flash.api_key && (
                  <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <div className="font-bold">New API key</div>
                    <div className="mt-1 break-all font-mono text-xs">{flash.api_key}</div>
                  </div>
                )}
                {actions}
              </div>
            )}
          </header>

          <main className="min-w-0 flex-1 p-4 sm:p-6">{children}</main>

          <footer className="border-t border-slate-200 bg-white px-4 py-4 text-xs text-slate-500 sm:px-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <span className="font-semibold text-slate-700">WaFlow Cloud</span>
                <span> - Multi-tenant WhatsApp automation</span>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <span>{auth.user?.name || 'User'}</span>
                <span className="capitalize">{auth.user?.role || 'guest'}</span>
              </div>
            </div>
          </footer>
        </div>
      </div>
    </div>
  );
}
