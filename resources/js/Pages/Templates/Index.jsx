import React from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import {
  ArrowPathIcon,
  CloudArrowUpIcon,
  ExclamationTriangleIcon,
  LinkIcon,
} from '@heroicons/react/24/outline';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

function statusTone(status) {
  const normalized = String(status || '').toLowerCase();
  if (normalized === 'approved') return 'bg-emerald-100 text-emerald-700';
  if (normalized === 'pending') return 'bg-amber-100 text-amber-700';
  if (normalized === 'rejected' || normalized === 'sync_failed') return 'bg-rose-100 text-rose-700';
  return 'bg-slate-100 text-slate-700';
}

export default function TemplatesIndex({ templates, metaConnected, metaBusinessAccountId, metaChannel }) {
  const { props } = usePage();
  const canManage = can(props, 'templates.manage');
  const form = useForm({
    name: '',
    language: 'en',
    category: 'utility',
    body: '',
    submit_to_meta: true,
  });
  const syncMetaForm = useForm({});

  const createTemplate = (event) => {
    event.preventDefault();
    form.post('/templates', {
      preserveScroll: true,
      onSuccess: () => form.reset('name', 'body'),
    });
  };

  const syncTemplate = (templateId) => {
    router.post(`/templates/${templateId}/sync`, {}, { preserveScroll: true });
  };

  const syncFromMeta = () => {
    syncMetaForm.post('/templates/sync-from-meta', { preserveScroll: true });
  };

  const deleteTemplate = (templateId) => {
    if (!window.confirm('Delete this template?')) return;
    router.delete(`/templates/${templateId}`, { preserveScroll: true });
  };

  return (
    <AppLayout title="Template Manager" subtitle="WhatsApp templates, approval, and sync">
      <Head title="Template Manager" />

      <div className="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="text-sm font-bold uppercase tracking-wide text-slate-600">Meta Connection</h2>
            <p className="mt-1 text-sm text-slate-600">
              {metaConnected ? 'Connected to tenant WhatsApp Business account.' : 'Connect token + business account ID from Settings first.'}
            </p>
            <p className="mt-1 text-xs text-slate-500">WABA ID: {metaBusinessAccountId || '-'}</p>
            <p className="mt-1 text-xs text-slate-500">
              Channel: {metaChannel ? `${metaChannel.name} (${metaChannel.channel_key})` : 'Tenant default'}
            </p>
          </div>
          {canManage && (
            <button
              type="button"
              onClick={syncFromMeta}
              disabled={syncMetaForm.processing || !metaConnected}
              className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
            >
              <ArrowPathIcon className="h-4 w-4" />
              {syncMetaForm.processing ? 'Syncing...' : 'Fetch From Meta'}
            </button>
          )}
        </div>
      </div>

      {canManage && (
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <form onSubmit={createTemplate} className="grid gap-3 md:grid-cols-2">
          <input
            value={form.data.name}
            onChange={(event) => form.setData('name', event.target.value)}
            placeholder="Template name"
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
          <select
            value={form.data.language}
            onChange={(event) => form.setData('language', event.target.value)}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
          >
            <option value="en">English</option>
            <option value="hi">Hindi</option>
          </select>
          <select
            value={form.data.category}
            onChange={(event) => form.setData('category', event.target.value)}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
          >
            <option value="utility">Utility</option>
            <option value="marketing">Marketing</option>
            <option value="authentication">Authentication</option>
          </select>
          <div />
          <textarea
            value={form.data.body}
            onChange={(event) => form.setData('body', event.target.value)}
            placeholder="Template body text (Meta BODY component)"
            className="md:col-span-2 min-h-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
          <label className="md:col-span-2 flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">
            <input
              type="checkbox"
              checked={form.data.submit_to_meta}
              onChange={(event) => form.setData('submit_to_meta', event.target.checked)}
            />
            Submit to Meta for approval after save
          </label>
          <div className="md:col-span-2">
            <button
              type="submit"
              disabled={form.processing}
              className="inline-flex items-center gap-2 rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
            >
              <CloudArrowUpIcon className="h-4 w-4" />
              {form.processing ? 'Saving...' : 'Save Template'}
            </button>
          </div>
        </form>
      </div>
      )}

      <div className="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table className="min-w-full divide-y divide-slate-200 text-sm">
          <thead className="bg-slate-50">
            <tr>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Name</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Language</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Category</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Status</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Meta ID</th>
              <th className="px-4 py-3 text-left font-semibold text-slate-600">Last Sync</th>
              <th className="px-4 py-3 text-right font-semibold text-slate-600">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {(templates || []).map((template) => (
              <tr key={template.id}>
                <td className="px-4 py-3">
                  <p className="font-medium text-slate-800">{template.name}</p>
                  <p className="text-xs text-slate-500">
                    {template.components?.body || 'No body'}
                  </p>
                </td>
                <td className="px-4 py-3 text-slate-600">{template.language}</td>
                <td className="px-4 py-3 text-slate-600">{template.category}</td>
                <td className="px-4 py-3">
                  <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${statusTone(template.status)}`}>
                    {template.status}
                  </span>
                  {template.last_error && (
                    <div className="mt-1 inline-flex items-center gap-1 rounded bg-rose-50 px-2 py-0.5 text-[11px] text-rose-700">
                      <ExclamationTriangleIcon className="h-3.5 w-3.5" />
                      {template.last_error}
                    </div>
                  )}
                </td>
                <td className="px-4 py-3 text-xs text-slate-600">
                  {template.meta_template_id ? (
                    <span className="inline-flex items-center gap-1 rounded bg-slate-100 px-2 py-1 font-mono">
                      <LinkIcon className="h-3.5 w-3.5" />
                      {template.meta_template_id}
                    </span>
                  ) : '-'}
                </td>
                <td className="px-4 py-3 text-xs text-slate-500">
                  {template.synced_at || '-'}
                </td>
                <td className="px-4 py-3">
                  {canManage && (
                    <div className="flex justify-end gap-2">
                      <button
                        type="button"
                        disabled={!metaConnected}
                        onClick={() => syncTemplate(template.id)}
                        className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                      >
                        Submit / Refresh
                      </button>
                      <button
                        type="button"
                        onClick={() => deleteTemplate(template.id)}
                        className="rounded-md bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700"
                      >
                        Delete
                      </button>
                    </div>
                  )}
                </td>
              </tr>
            ))}
            {(!templates || templates.length === 0) && (
              <tr>
                <td colSpan={7} className="px-4 py-10 text-center text-slate-500">
                  No templates yet.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </AppLayout>
  );
}
