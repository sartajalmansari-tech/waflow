import React from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { BuildingOffice2Icon, CircleStackIcon, CursorArrowRaysIcon, PlusIcon, UsersIcon } from '@heroicons/react/24/outline';

const PLANS = ['starter', 'growth', 'scale', 'enterprise'];
const STATUSES = ['trial', 'active', 'past_due', 'suspended'];

function toneForStatus(status) {
  return {
    active: 'bg-emerald-100 text-emerald-800',
    trial: 'bg-cyan-100 text-cyan-800',
    past_due: 'bg-amber-100 text-amber-800',
    suspended: 'bg-rose-100 text-rose-800',
  }[status] || 'bg-slate-100 text-slate-700';
}

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">{label}</span>
      {children}
    </label>
  );
}

function TextInput(props) {
  return <input {...props} className="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100" />;
}

function SelectInput({ children, ...props }) {
  return <select {...props} className="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100">{children}</select>;
}

function SummaryCard({ label, value, icon: Icon }) {
  return (
    <div className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
      <div className="flex items-center justify-between gap-3">
        <div>
          <div className="text-xs font-bold uppercase tracking-wide text-slate-500">{label}</div>
          <div className="mt-1 text-2xl font-black text-slate-950">{value}</div>
        </div>
        <div className="grid h-10 w-10 place-items-center rounded-lg bg-slate-100 text-slate-700">
          <Icon className="h-5 w-5" />
        </div>
      </div>
    </div>
  );
}

export default function TenantsIndex({ tenants, currentTenantId }) {
  const form = useForm({
    name: '',
    slug: '',
    owner_name: '',
    owner_email: '',
    owner_password: 'password',
    billing_email: '',
    plan: 'starter',
    status: 'trial',
    monthly_message_limit: 1000,
    install_demo: true,
  });

  const createTenant = (event) => {
    event.preventDefault();
    form.post('/tenants', {
      preserveScroll: true,
      onSuccess: () => form.reset(),
    });
  };

  const switchTenant = (tenantId) => {
    router.post(`/tenants/${tenantId}/switch`, {}, { preserveScroll: true });
  };

  const deleteTenant = (tenantId) => {
    if (!window.confirm('Delete this tenant/company?')) return;
    router.delete(`/tenants/${tenantId}`, { preserveScroll: true });
  };

  const totalUsers = (tenants || []).reduce((total, tenant) => total + (tenant.users_count || 0), 0);
  const totalContacts = (tenants || []).reduce((total, tenant) => total + (tenant.contacts_count || 0), 0);

  return (
    <AppLayout title="Tenants" subtitle="Companies, plans, owners, and isolated workspaces">
      <Head title="Tenants" />

      <div className="grid gap-4 md:grid-cols-3">
        <SummaryCard label="Companies" value={(tenants || []).length} icon={BuildingOffice2Icon} />
        <SummaryCard label="Members" value={totalUsers} icon={UsersIcon} />
        <SummaryCard label="Contacts" value={totalContacts} icon={CircleStackIcon} />
      </div>

      <div className="mt-5 grid gap-5 xl:grid-cols-[380px_minmax(0,1fr)]">
        <section className="rounded-lg border border-slate-200 bg-white shadow-sm">
          <div className="flex items-center gap-2 border-b border-slate-200 px-4 py-3">
            <PlusIcon className="h-5 w-5 text-slate-600" />
            <h2 className="text-sm font-bold text-slate-900">New Tenant</h2>
          </div>
          <form onSubmit={createTenant} className="space-y-3 p-4">
            <Field label="Company">
              <TextInput value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
            </Field>
            <Field label="Slug">
              <TextInput value={form.data.slug} onChange={(event) => form.setData('slug', event.target.value)} />
            </Field>
            <Field label="Owner Name">
              <TextInput value={form.data.owner_name} onChange={(event) => form.setData('owner_name', event.target.value)} />
            </Field>
            <Field label="Owner Email">
              <TextInput type="email" value={form.data.owner_email} onChange={(event) => form.setData('owner_email', event.target.value)} />
            </Field>
            <Field label="Owner Password">
              <TextInput type="password" value={form.data.owner_password} onChange={(event) => form.setData('owner_password', event.target.value)} />
            </Field>
            <Field label="Billing Email">
              <TextInput type="email" value={form.data.billing_email} onChange={(event) => form.setData('billing_email', event.target.value)} />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Plan">
                <SelectInput value={form.data.plan} onChange={(event) => form.setData('plan', event.target.value)}>
                  {PLANS.map((plan) => <option key={plan} value={plan}>{plan}</option>)}
                </SelectInput>
              </Field>
              <Field label="Status">
                <SelectInput value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                  {STATUSES.map((status) => <option key={status} value={status}>{status}</option>)}
                </SelectInput>
              </Field>
            </div>
            <Field label="Monthly Message Limit">
              <TextInput type="number" min="0" value={form.data.monthly_message_limit} onChange={(event) => form.setData('monthly_message_limit', event.target.value)} />
            </Field>
            <label className="flex items-center gap-2 text-sm font-semibold text-slate-700">
              <input type="checkbox" checked={form.data.install_demo} onChange={(event) => form.setData('install_demo', event.target.checked)} className="h-4 w-4 rounded border-slate-300 text-cyan-600" />
              Install demo data
            </label>
            <button type="submit" disabled={form.processing} className="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white transition hover:bg-slate-800 disabled:opacity-60">
              {form.processing ? 'Creating...' : 'Create Tenant'}
            </button>
          </form>
        </section>

        <section className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 px-4 py-3 text-sm font-bold text-slate-900">Workspace Directory</div>
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50">
                <tr>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Company</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Plan</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Usage</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">API Prefix</th>
                  <th className="px-4 py-3 text-right font-semibold text-slate-600">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {(tenants || []).map((tenant) => (
                  <tr key={tenant.id} className="align-top">
                    <td className="px-4 py-3">
                      <div className="font-semibold text-slate-900">{tenant.name}</div>
                      <div className="text-xs text-slate-500">{tenant.slug || '-'}</div>
                      <div className="mt-2 flex flex-wrap gap-1.5">
                        <span className={`rounded-full px-2 py-0.5 text-[11px] font-bold ${toneForStatus(tenant.status)}`}>{tenant.status || 'trial'}</span>
                        {tenant.id === currentTenantId && <span className="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-bold text-white">Active</span>}
                      </div>
                    </td>
                    <td className="px-4 py-3 text-slate-700">
                      <div className="font-semibold capitalize">{tenant.plan || 'starter'}</div>
                      <div className="text-xs text-slate-500">{tenant.monthly_message_limit || 0} messages</div>
                    </td>
                    <td className="px-4 py-3 text-slate-600">
                      <div>{tenant.users_count || 0} members</div>
                      <div>{tenant.flows_count || 0} flows</div>
                      <div>{tenant.contacts_count || 0} contacts</div>
                    </td>
                    <td className="max-w-56 break-all px-4 py-3 font-mono text-xs text-slate-500">{tenant.api_key_prefix || '-'}</td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => switchTenant(tenant.id)} disabled={tenant.id === currentTenantId} className="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50">
                          <CursorArrowRaysIcon className="h-4 w-4" />
                          Switch
                        </button>
                        {tenant.id !== currentTenantId && (
                          <button type="button" onClick={() => deleteTenant(tenant.id)} className="rounded-lg border border-rose-300 bg-rose-50 px-3 py-1.5 text-xs font-bold text-rose-700 transition hover:bg-rose-100">
                            Delete
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
                {(!tenants || tenants.length === 0) && (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center text-slate-500">No tenants found.</td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </AppLayout>
  );
}
