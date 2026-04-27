import React, { useEffect, useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { ShieldCheckIcon, UserCircleIcon, UserGroupIcon, UserPlusIcon } from '@heroicons/react/24/outline';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

function roleTone(role) {
  return {
    owner: 'bg-amber-100 text-amber-800',
    admin: 'bg-cyan-100 text-cyan-800',
    agent: 'bg-emerald-100 text-emerald-800',
    billing: 'bg-violet-100 text-violet-800',
    viewer: 'bg-slate-100 text-slate-700',
  }[role] || 'bg-slate-100 text-slate-700';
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
  return <input {...props} className="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100 disabled:bg-slate-100" />;
}

function SelectInput({ children, ...props }) {
  return <select {...props} className="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100 disabled:bg-slate-100">{children}</select>;
}

function Stat({ label, value, icon: Icon }) {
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

export default function TeamIndex({ members, roleCounts, roles }) {
  const { props } = usePage();
  const canManage = can(props, 'team.manage');
  const [selectedMemberId, setSelectedMemberId] = useState(members?.[0]?.id || null);

  const selectedMember = useMemo(
    () => (members || []).find((member) => member.id === selectedMemberId) || null,
    [members, selectedMemberId]
  );

  const createForm = useForm({ name: '', email: '', role: 'agent', password: '' });
  const updateForm = useForm({
    name: selectedMember?.name || '',
    email: selectedMember?.email || '',
    role: selectedMember?.role || 'agent',
    password: '',
  });

  useEffect(() => {
    updateForm.setData({
      name: selectedMember?.name || '',
      email: selectedMember?.email || '',
      role: selectedMember?.role || 'agent',
      password: '',
    });
  }, [selectedMemberId, members]);

  const createMember = (event) => {
    event.preventDefault();
    createForm.post('/team', {
      preserveScroll: true,
      onSuccess: () => createForm.reset(),
    });
  };

  const updateMember = (event) => {
    event.preventDefault();
    if (!selectedMember) return;
    updateForm.put(`/team/${selectedMember.id}`, { preserveScroll: true });
  };

  const deleteMember = () => {
    if (!selectedMember || !window.confirm('Delete this team member?')) return;
    router.delete(`/team/${selectedMember.id}`, {
      preserveScroll: true,
      onSuccess: () => setSelectedMemberId(null),
    });
  };

  return (
    <AppLayout title="Team" subtitle="Tenant members, roles, and access control">
      <Head title="Team" />

      <div className="grid gap-4 md:grid-cols-3">
        <Stat label="Members" value={(members || []).length} icon={UserGroupIcon} />
        <Stat label="Owners" value={roleCounts?.owner || 0} icon={ShieldCheckIcon} />
        <Stat label="Agents" value={roleCounts?.agent || 0} icon={UserCircleIcon} />
      </div>

      <div className="mt-5 grid gap-5 xl:grid-cols-[360px_minmax(0,1fr)]">
        {canManage && (
          <section className="rounded-lg border border-slate-200 bg-white shadow-sm">
            <div className="flex items-center gap-2 border-b border-slate-200 px-4 py-3">
              <UserPlusIcon className="h-5 w-5 text-slate-600" />
              <h2 className="text-sm font-bold text-slate-900">Add Member</h2>
            </div>
            <form onSubmit={createMember} className="space-y-3 p-4">
              <Field label="Name">
                <TextInput value={createForm.data.name} onChange={(event) => createForm.setData('name', event.target.value)} />
              </Field>
              <Field label="Email">
                <TextInput type="email" value={createForm.data.email} onChange={(event) => createForm.setData('email', event.target.value)} />
              </Field>
              <Field label="Role">
                <SelectInput value={createForm.data.role} onChange={(event) => createForm.setData('role', event.target.value)}>
                  {(roles || []).map((role) => <option key={role} value={role}>{role}</option>)}
                </SelectInput>
              </Field>
              <Field label="Password">
                <TextInput type="password" value={createForm.data.password} onChange={(event) => createForm.setData('password', event.target.value)} />
              </Field>
              <button type="submit" disabled={createForm.processing} className="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white hover:bg-slate-800 disabled:opacity-60">
                {createForm.processing ? 'Creating...' : 'Create Member'}
              </button>
            </form>
          </section>
        )}

        <section className={canManage ? 'grid gap-5 lg:grid-cols-[minmax(0,1fr)_360px]' : 'grid gap-5'}>
          <div className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div className="border-b border-slate-200 px-4 py-3 text-sm font-bold text-slate-900">Members</div>
            <div className="overflow-x-auto">
              <table className="min-w-full divide-y divide-slate-200 text-sm">
                <thead className="bg-slate-50">
                  <tr>
                    <th className="px-4 py-3 text-left font-semibold text-slate-600">Name</th>
                    <th className="px-4 py-3 text-left font-semibold text-slate-600">Role</th>
                    <th className="px-4 py-3 text-left font-semibold text-slate-600">Updated</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {(members || []).map((member) => (
                    <tr key={member.id} onClick={() => setSelectedMemberId(member.id)} className={`cursor-pointer transition hover:bg-slate-50 ${selectedMemberId === member.id ? 'bg-cyan-50' : ''}`}>
                      <td className="px-4 py-3">
                        <div className="font-semibold text-slate-900">{member.name}</div>
                        <div className="text-xs text-slate-500">{member.email}</div>
                      </td>
                      <td className="px-4 py-3">
                        <span className={`rounded-full px-2.5 py-1 text-xs font-bold ${roleTone(member.role)}`}>{member.role}</span>
                      </td>
                      <td className="px-4 py-3 text-slate-500">{member.updated_at || '-'}</td>
                    </tr>
                  ))}
                  {(!members || members.length === 0) && (
                    <tr>
                      <td colSpan={3} className="px-4 py-10 text-center text-slate-500">No members found.</td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {canManage && (
            <div className="rounded-lg border border-slate-200 bg-white shadow-sm">
              <div className="border-b border-slate-200 px-4 py-3 text-sm font-bold text-slate-900">Member Details</div>
              <div className="p-4">
                {!selectedMember && <p className="text-sm text-slate-500">Select a member.</p>}
                {selectedMember && (
                  <form onSubmit={updateMember} className="space-y-3">
                    <Field label="Name">
                      <TextInput value={updateForm.data.name} onChange={(event) => updateForm.setData('name', event.target.value)} />
                    </Field>
                    <Field label="Email">
                      <TextInput type="email" value={updateForm.data.email} onChange={(event) => updateForm.setData('email', event.target.value)} />
                    </Field>
                    <Field label="Role">
                      <SelectInput value={updateForm.data.role} onChange={(event) => updateForm.setData('role', event.target.value)}>
                        {(roles || []).map((role) => <option key={role} value={role}>{role}</option>)}
                      </SelectInput>
                    </Field>
                    <Field label="New Password">
                      <TextInput type="password" value={updateForm.data.password} onChange={(event) => updateForm.setData('password', event.target.value)} />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                      <button type="submit" disabled={updateForm.processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white hover:bg-slate-800 disabled:opacity-60">
                        {updateForm.processing ? 'Saving...' : 'Save'}
                      </button>
                      <button type="button" onClick={deleteMember} className="rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-sm font-bold text-rose-700 hover:bg-rose-100">
                        Delete
                      </button>
                    </div>
                  </form>
                )}
              </div>
            </div>
          )}
        </section>
      </div>
    </AppLayout>
  );
}
