import React from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

export default function FlowsIndex({ flows }) {
  const { props } = usePage();
  const canManage = can(props, 'flows.manage');
  const form = useForm({ name: '' });

  const createFlow = (event) => {
    event.preventDefault();
    form.post('/flows', {
      preserveScroll: true,
      onSuccess: () => form.reset(),
    });
  };

  const deleteFlow = (flowId) => {
    if (!window.confirm('Delete this flow? This action cannot be undone.')) return;
    router.delete(`/flows/${flowId}`, { preserveScroll: true });
  };

  return (
    <AppLayout title="Flow List" subtitle="Create, edit, and manage automation flows">
      <Head title="Flows" />

      {canManage && (
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form onSubmit={createFlow} className="flex flex-wrap items-center gap-3">
          <input
            type="text"
            value={form.data.name}
            onChange={(event) => form.setData('name', event.target.value)}
            placeholder="New flow name"
            className="min-w-[220px] flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-sky-400 focus:outline-none"
          />
          <button
            type="submit"
            disabled={form.processing}
            className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
          >
            {form.processing ? 'Creating...' : 'Create Flow'}
          </button>
        </form>
      </div>
      )}

      <div className="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table className="min-w-full divide-y divide-slate-200 text-sm">
          <thead className="bg-slate-50">
            <tr>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Name</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Channel</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Status</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Updated</th>
              <th className="px-4 py-3 text-right font-semibold text-slate-600">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {(flows || []).map((flow) => (
              <tr key={flow.id}>
                <td className="px-4 py-3 font-medium text-slate-800">{flow.name}</td>
                <td className="px-4 py-3 text-slate-600">
                  {flow.default_whatsapp_channel_name
                    ? `${flow.default_whatsapp_channel_name} (${flow.default_whatsapp_channel_key})`
                    : 'Any/default'}
                </td>
                <td className="px-4 py-3">
                  <span
                    className={`rounded-full px-2.5 py-1 text-xs font-semibold ${
                      flow.is_active
                        ? 'bg-emerald-100 text-emerald-700'
                        : 'bg-slate-100 text-slate-600'
                    }`}
                  >
                    {flow.is_active ? 'Active' : 'Inactive'}
                  </span>
                </td>
                <td className="px-4 py-3 text-slate-500">{flow.updated_at || '-'}</td>
                <td className="px-4 py-3">
                  <div className="flex justify-end gap-2">
                    <Link
                      href={`/flows/${flow.id}/builder`}
                      className="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                      Edit
                    </Link>
                    {canManage && (
                      <button
                        type="button"
                        onClick={() => deleteFlow(flow.id)}
                        className="rounded-md bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700"
                      >
                        Delete
                      </button>
                    )}
                  </div>
                </td>
              </tr>
            ))}
            {(!flows || flows.length === 0) && (
              <tr>
                <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
                  No flows created yet.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </AppLayout>
  );
}
