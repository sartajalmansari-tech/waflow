import React from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

export default function TemplatesIndex({ templates }) {
  const { props } = usePage();
  const canManage = can(props, 'templates.manage');
  const form = useForm({
    name: '',
    language: 'en',
    category: 'utility',
    body: '',
  });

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

  const deleteTemplate = (templateId) => {
    if (!window.confirm('Delete this template?')) return;
    router.delete(`/templates/${templateId}`, { preserveScroll: true });
  };

  return (
    <AppLayout title="Template Manager" subtitle="WhatsApp templates, approval, and sync">
      <Head title="Template Manager" />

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
            placeholder="Template body text"
            className="md:col-span-2 min-h-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
          />
          <div className="md:col-span-2">
            <button
              type="submit"
              className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
            >
              Create Template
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
                  <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                    {template.status}
                  </span>
                </td>
                <td className="px-4 py-3">
                  {canManage && (
                    <div className="flex justify-end gap-2">
                      <button
                        type="button"
                        onClick={() => syncTemplate(template.id)}
                        className="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                      >
                        Approve / Sync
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
                <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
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
