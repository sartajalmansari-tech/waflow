import React, { useEffect, useMemo } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

export default function ContactsIndex({ contacts, tags, selectedContactId, history }) {
  const { props } = usePage();
  const canManage = can(props, 'contacts.manage');
  const selectedContact = useMemo(
    () => (contacts || []).find((contact) => contact.id === selectedContactId) || null,
    [contacts, selectedContactId]
  );

  const createForm = useForm({
    name: '',
    phone: '',
  });
  const tagForm = useForm({
    name: '',
    color: '#0ea5e9',
  });

  const updateForm = useForm({
    name: selectedContact?.name || '',
    phone: selectedContact?.phone || '',
    tag_ids: selectedContact?.tags?.map((tag) => tag.id) || [],
  });

  useEffect(() => {
    updateForm.setData({
      name: selectedContact?.name || '',
      phone: selectedContact?.phone || '',
      tag_ids: selectedContact?.tags?.map((tag) => tag.id) || [],
    });
  }, [selectedContactId]);

  const createContact = (event) => {
    event.preventDefault();
    createForm.post('/contacts', {
      preserveScroll: true,
      onSuccess: () => createForm.reset(),
    });
  };

  const createTag = (event) => {
    event.preventDefault();
    tagForm.post('/contacts/tags', {
      preserveScroll: true,
      onSuccess: () => tagForm.reset('name'),
    });
  };

  const updateContact = (event) => {
    event.preventDefault();
    if (!selectedContact) return;

    updateForm.put(`/contacts/${selectedContact.id}`, {
      preserveScroll: true,
    });
  };

  const toggleTag = (tagId) => {
    const current = new Set(updateForm.data.tag_ids || []);
    if (current.has(tagId)) {
      current.delete(tagId);
    } else {
      current.add(tagId);
    }
    updateForm.setData('tag_ids', Array.from(current));
  };

  const deleteContact = (contactId) => {
    if (!window.confirm('Delete this contact?')) return;
    router.delete(`/contacts/${contactId}`, { preserveScroll: true });
  };

  return (
    <AppLayout title="Contacts CRM" subtitle="Phonebook, tags, and conversation history">
      <Head title="Contacts" />

      <div className="grid gap-5 xl:grid-cols-[340px_minmax(0,1fr)]">
        <section className="space-y-4">
          {canManage && (
          <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">
              Add Contact
            </h2>
            <form onSubmit={createContact} className="space-y-2">
              <input
                value={createForm.data.name}
                onChange={(event) => createForm.setData('name', event.target.value)}
                placeholder="Name"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <input
                value={createForm.data.phone}
                onChange={(event) => createForm.setData('phone', event.target.value)}
                placeholder="Phone (with country code)"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <button
                type="submit"
                className="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white"
              >
                Add
              </button>
            </form>
          </div>
          )}

          {canManage && (
          <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 className="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">
              Create Tag
            </h2>
            <form onSubmit={createTag} className="space-y-2">
              <input
                value={tagForm.data.name}
                onChange={(event) => tagForm.setData('name', event.target.value)}
                placeholder="Tag name"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <input
                value={tagForm.data.color}
                onChange={(event) => tagForm.setData('color', event.target.value)}
                placeholder="#0ea5e9"
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
              />
              <button
                type="submit"
                className="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white"
              >
                Add Tag
              </button>
            </form>
          </div>
          )}

          <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">
              Phone List
            </div>
            <div className="max-h-[560px] overflow-auto">
              {(contacts || []).map((contact) => (
                <Link
                  key={contact.id}
                  href={`/contacts?contact=${contact.id}`}
                  className={`block border-b border-slate-100 px-4 py-3 transition hover:bg-slate-50 ${
                    selectedContactId === contact.id ? 'bg-sky-50' : ''
                  }`}
                >
                  <p className="font-medium text-slate-800">
                    {contact.name || 'Unnamed Contact'}
                  </p>
                  <p className="text-xs text-slate-500">{contact.phone}</p>
                </Link>
              ))}
              {(!contacts || contacts.length === 0) && (
                <p className="px-4 py-8 text-center text-sm text-slate-500">No contacts yet.</p>
              )}
            </div>
          </div>
        </section>

        <section className="space-y-4">
          <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-sm font-semibold uppercase tracking-wide text-slate-500">
                Contact Profile
              </h2>
              {selectedContact && canManage && (
                <button
                  type="button"
                  onClick={() => deleteContact(selectedContact.id)}
                  className="rounded-md bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white"
                >
                  Delete
                </button>
              )}
            </div>

            {!selectedContact && (
              <p className="text-sm text-slate-500">Select a contact from left panel.</p>
            )}

            {selectedContact && canManage && (
              <form onSubmit={updateContact} className="space-y-3">
                <input
                  value={updateForm.data.name}
                  onChange={(event) => updateForm.setData('name', event.target.value)}
                  placeholder="Name"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <input
                  value={updateForm.data.phone}
                  onChange={(event) => updateForm.setData('phone', event.target.value)}
                  placeholder="Phone"
                  className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />

                <div>
                  <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Tags
                  </p>
                  <div className="flex flex-wrap gap-2">
                    {(tags || []).map((tag) => {
                      const active = (updateForm.data.tag_ids || []).includes(tag.id);

                      return (
                        <button
                          key={tag.id}
                          type="button"
                          onClick={() => toggleTag(tag.id)}
                          className={`rounded-full border px-3 py-1 text-xs font-semibold ${
                            active
                              ? 'border-sky-400 bg-sky-100 text-sky-700'
                              : 'border-slate-300 bg-white text-slate-600'
                          }`}
                        >
                          {tag.name}
                        </button>
                      );
                    })}
                    {(!tags || tags.length === 0) && (
                      <p className="text-xs text-slate-500">
                        No tags yet. Create from backend seeder or DB.
                      </p>
                    )}
                  </div>
                </div>

                <button
                  type="submit"
                  className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                  Save Contact
                </button>
              </form>
            )}

            {selectedContact && !canManage && (
              <div className="space-y-3 text-sm">
                <div>
                  <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Name
                  </div>
                  <div className="mt-1 font-medium text-slate-900">
                    {selectedContact.name || 'Unnamed Contact'}
                  </div>
                </div>
                <div>
                  <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                    Phone
                  </div>
                  <div className="mt-1 text-slate-700">{selectedContact.phone}</div>
                </div>
              </div>
            )}
          </div>

          <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">
              Conversation History
            </div>
            <div className="max-h-[420px] space-y-2 overflow-auto p-4">
              {(history || []).map((message) => (
                <div
                  key={message.id}
                  className={`max-w-[80%] rounded-xl px-3 py-2 text-sm ${
                    message.direction === 'outbound'
                      ? 'ml-auto bg-slate-900 text-white'
                      : 'bg-slate-100 text-slate-700'
                  }`}
                >
                  <p>{message.body || '-'}</p>
                  <p className="mt-1 text-[11px] opacity-70">{message.created_at}</p>
                </div>
              ))}
              {(!history || history.length === 0) && (
                <p className="text-sm text-slate-500">No conversation history found.</p>
              )}
            </div>
          </div>
        </section>
      </div>
    </AppLayout>
  );
}
