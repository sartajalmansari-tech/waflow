import React from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

export default function TenantsIndex({ tenants, currentTenantId }) {
  const form = useForm({
    name: '',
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

  return (
    <AppLayout title="Tenant System" subtitle="Manage multiple companies and isolated data">
      <Head title="Tenants" />

      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form onSubmit={createTenant} className="flex flex-wrap items-center gap-3">
          <input
            value={form.data.name}
            onChange={(event) => form.setData('name', event.target.value)}
            placeholder="Company name"
            className="min-w-[220px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
          <button
            type="submit"
            className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
          >
            Add Company
          </button>
        </form>
      </div>

      <div className="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table className="min-w-full divide-y divide-slate-200 text-sm">
          <thead className="bg-slate-50">
            <tr>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Company</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">API Key</th>
              <th className="px-4 py-3 text-right font-semibold text-slate-600">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {(tenants || []).map((tenant) => (
              <tr key={tenant.id}>
                <td className="px-4 py-3">
                  <p className="font-medium text-slate-800">{tenant.name}</p>
                  {tenant.id === currentTenantId && (
                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                      Active
                    </span>
                  )}
                </td>
                <td className="px-4 py-3 font-mono text-xs text-slate-500">{tenant.api_key}</td>
                <td className="px-4 py-3">
                  <div className="flex justify-end gap-2">
                    <button
                      type="button"
                      onClick={() => switchTenant(tenant.id)}
                      className="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700"
                    >
                      Switch
                    </button>
                    {tenant.id !== currentTenantId && (
                      <button
                        type="button"
                        onClick={() => deleteTenant(tenant.id)}
                        className="rounded-md bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white"
                      >
                        Delete
                      </button>
                    )}
                  </div>
                </td>
              </tr>
            ))}
            {(!tenants || tenants.length === 0) && (
              <tr>
                <td colSpan={3} className="px-4 py-10 text-center text-slate-500">
                  No tenants found.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </AppLayout>
  );
}
