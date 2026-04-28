import React, { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';

const OPERATORS = [
  '=',
  '!=',
  'contains',
  'starts_with',
  'ends_with',
  'in',
  'not_in',
  'regex',
  '>',
  '<',
  '>=',
  '<=',
  'exists',
  'not_exists',
  'empty',
  'not_empty',
];

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

function emptyCondition() {
  return { field: '', operator: 'contains', value: '' };
}

function normalizedConditions(conditions) {
  return (conditions || [])
    .filter((item) => (item?.field || '').trim() !== '')
    .map((item) => ({
      field: (item.field || '').trim(),
      operator: item.operator || '=',
      value: item.value ?? '',
    }));
}

function ConditionRows({ conditions, setConditions, disabled }) {
  const update = (index, key, value) => {
    const next = [...conditions];
    next[index] = { ...next[index], [key]: value };
    setConditions(next);
  };

  const remove = (index) => {
    const next = conditions.filter((_, idx) => idx !== index);
    setConditions(next.length ? next : [emptyCondition()]);
  };

  return (
    <div className="space-y-2">
      {conditions.map((condition, index) => (
        <div key={`condition-${index}`} className="grid gap-2 md:grid-cols-[minmax(0,1fr)_180px_minmax(0,1fr)_auto]">
          <input
            disabled={disabled}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
            placeholder="payload field (e.g. data.status)"
            value={condition.field || ''}
            onChange={(event) => update(index, 'field', event.target.value)}
          />
          <select
            disabled={disabled}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
            value={condition.operator || '='}
            onChange={(event) => update(index, 'operator', event.target.value)}
          >
            {OPERATORS.map((operator) => (
              <option key={operator} value={operator}>
                {operator}
              </option>
            ))}
          </select>
          <input
            disabled={disabled}
            className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
            placeholder="match value"
            value={condition.value ?? ''}
            onChange={(event) => update(index, 'value', event.target.value)}
          />
          <button
            type="button"
            disabled={disabled}
            onClick={() => remove(index)}
            className="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 disabled:opacity-50"
          >
            Remove
          </button>
        </div>
      ))}
    </div>
  );
}

export default function EventsIndex({ flows, triggers, recentEvents, eventEndpoint, inboundFallback, channels }) {
  const { props } = usePage();
  const canManage = can(props, 'flows.manage');

  const defaultFlowId = useMemo(() => (flows?.[0]?.id ? String(flows[0].id) : ''), [flows]);
  const [createConditions, setCreateConditions] = useState([emptyCondition()]);
  const [editConditions, setEditConditions] = useState([emptyCondition()]);
  const [editId, setEditId] = useState(null);

  const createForm = useForm({
    event_name: '',
    flow_id: defaultFlowId,
    whatsapp_channel_id: '',
    conditions: [],
  });

  const behaviorForm = useForm({
    inbound_fallback: inboundFallback || 'free_chat',
  });

  const editForm = useForm({
    event_name: '',
    flow_id: '',
    whatsapp_channel_id: '',
    conditions: [],
  });

  const submitCreate = (event) => {
    event.preventDefault();
    createForm
      .transform((data) => ({
        ...data,
        whatsapp_channel_id: data.whatsapp_channel_id || null,
        conditions: normalizedConditions(createConditions),
      }))
      .post('/events/triggers', {
      preserveScroll: true,
      onSuccess: () => {
        createForm.reset('event_name');
        createForm.setData('whatsapp_channel_id', '');
        setCreateConditions([emptyCondition()]);
      },
      });
  };

  const startEdit = (trigger) => {
    setEditId(trigger.id);
    editForm.setData('event_name', trigger.event_name);
    editForm.setData('flow_id', String(trigger.flow_id));
    editForm.setData('whatsapp_channel_id', trigger.whatsapp_channel_id ? String(trigger.whatsapp_channel_id) : '');
    editForm.setData('conditions', trigger.conditions || []);
    setEditConditions(
      trigger.conditions?.length
        ? trigger.conditions.map((condition) => ({
            field: condition.field || '',
            operator: condition.operator || '=',
            value: condition.value ?? '',
          }))
        : [emptyCondition()]
    );
  };

  const saveEdit = (event) => {
    event.preventDefault();
    if (!editId) return;

    editForm
      .transform((data) => ({
        ...data,
        whatsapp_channel_id: data.whatsapp_channel_id || null,
        conditions: normalizedConditions(editConditions),
      }))
      .put(`/events/triggers/${editId}`, {
      preserveScroll: true,
      onSuccess: () => {
        setEditId(null);
        setEditConditions([emptyCondition()]);
      },
      });
  };

  const deleteTrigger = (triggerId) => {
    if (!window.confirm('Delete this event trigger?')) return;
    router.delete(`/events/triggers/${triggerId}`, { preserveScroll: true });
  };

  const saveBehavior = (event) => {
    event.preventDefault();
    behaviorForm.put('/events/behavior', { preserveScroll: true });
  };

  const addCreateCondition = () => setCreateConditions([...createConditions, emptyCondition()]);
  const addEditCondition = () => setEditConditions([...editConditions, emptyCondition()]);

  return (
    <AppLayout title="Event Router" subtitle="Map external events to flows and control inbound fallback behavior">
      <Head title="Events" />

      <div className="space-y-5">
        <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
          <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-sm font-bold uppercase tracking-wide text-slate-600">Create Event Trigger</h2>
            <p className="mt-1 text-sm text-slate-500">
              API endpoint: <span className="font-mono text-xs">{eventEndpoint}</span>
            </p>

            <form onSubmit={submitCreate} className="mt-4 space-y-4">
              <div className="grid gap-3 md:grid-cols-2">
                <input
                  disabled={!canManage}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  placeholder="event name (e.g. order.created)"
                  value={createForm.data.event_name}
                  onChange={(event) => createForm.setData('event_name', event.target.value)}
                />
                <select
                  disabled={!canManage}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  value={createForm.data.flow_id}
                  onChange={(event) => createForm.setData('flow_id', event.target.value)}
                >
                  <option value="">Select flow</option>
                  {(flows || []).map((flow) => (
                    <option key={flow.id} value={flow.id}>
                      {flow.name}
                    </option>
                  ))}
                </select>
                <select
                  disabled={!canManage}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm md:col-span-2"
                  value={createForm.data.whatsapp_channel_id}
                  onChange={(event) => createForm.setData('whatsapp_channel_id', event.target.value)}
                >
                  <option value="">Any channel</option>
                  {(channels || []).map((channel) => (
                    <option key={channel.id} value={channel.id}>
                      {channel.name} ({channel.channel_key}){channel.is_default ? ' [default]' : ''}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <div className="mb-2 flex items-center justify-between">
                  <h3 className="text-xs font-bold uppercase tracking-wide text-slate-500">Conditions (optional)</h3>
                  <button
                    type="button"
                    disabled={!canManage}
                    onClick={addCreateCondition}
                    className="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                  >
                    Add Condition
                  </button>
                </div>
                <ConditionRows conditions={createConditions} setConditions={setCreateConditions} disabled={!canManage} />
              </div>

              {canManage && (
                <button
                  type="submit"
                  disabled={createForm.processing}
                  className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                >
                  {createForm.processing ? 'Saving...' : 'Save Trigger'}
                </button>
              )}
            </form>
          </section>

          <aside className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-sm font-bold uppercase tracking-wide text-slate-600">Inbound Fallback</h2>
            <p className="mt-2 text-sm text-slate-500">
              `whatsapp_inbound` trigger match na ho to kya karna hai.
            </p>
            <form onSubmit={saveBehavior} className="mt-4 space-y-3">
              <select
                disabled={!canManage}
                className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                value={behaviorForm.data.inbound_fallback}
                onChange={(event) => behaviorForm.setData('inbound_fallback', event.target.value)}
              >
                <option value="free_chat">Free Chat (no auto flow)</option>
                <option value="auto_latest_flow">Auto latest active flow</option>
              </select>
              {canManage && (
                <button
                  type="submit"
                  disabled={behaviorForm.processing}
                  className="w-full rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                >
                  {behaviorForm.processing ? 'Saving...' : 'Save Fallback'}
                </button>
              )}
            </form>
          </aside>
        </div>

        <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Trigger Rules</div>
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50">
                <tr>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Event</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Channel</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Flow</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Conditions</th>
                  <th className="px-4 py-3 text-right font-semibold text-slate-600">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {(triggers || []).map((trigger) => (
                  <tr key={trigger.id}>
                    <td className="px-4 py-3 font-medium text-slate-800">{trigger.event_name}</td>
                    <td className="px-4 py-3 text-slate-600">
                      {trigger.whatsapp_channel_name
                        ? `${trigger.whatsapp_channel_name} (${trigger.whatsapp_channel_key || '-'})`
                        : 'Any'}
                    </td>
                    <td className="px-4 py-3 text-slate-600">{trigger.flow_name || `Flow #${trigger.flow_id}`}</td>
                    <td className="px-4 py-3 text-xs text-slate-600">
                      {trigger.conditions?.length
                        ? trigger.conditions.map((condition, index) => (
                            <div key={`${trigger.id}-condition-${index}`}>
                              {condition.field} {condition.operator} {condition.value ?? ''}
                            </div>
                          ))
                        : 'Always'}
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex justify-end gap-2">
                        {canManage && (
                          <>
                            <button
                              type="button"
                              onClick={() => startEdit(trigger)}
                              className="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                              Edit
                            </button>
                            <button
                              type="button"
                              onClick={() => deleteTrigger(trigger.id)}
                              className="rounded-md bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700"
                            >
                              Delete
                            </button>
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
                {(!triggers || triggers.length === 0) && (
                  <tr>
                    <td colSpan={5} className="px-4 py-10 text-center text-slate-500">
                      No trigger rules configured.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </section>

        {editId && (
          <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-sm font-bold uppercase tracking-wide text-slate-600">Edit Trigger #{editId}</h2>
            <form onSubmit={saveEdit} className="mt-4 space-y-4">
              <div className="grid gap-3 md:grid-cols-2">
                <input
                  disabled={!canManage}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  value={editForm.data.event_name}
                  onChange={(event) => editForm.setData('event_name', event.target.value)}
                />
                <select
                  disabled={!canManage}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                  value={editForm.data.flow_id}
                  onChange={(event) => editForm.setData('flow_id', event.target.value)}
                >
                  <option value="">Select flow</option>
                  {(flows || []).map((flow) => (
                    <option key={flow.id} value={flow.id}>
                      {flow.name}
                    </option>
                  ))}
                </select>
                <select
                  disabled={!canManage}
                  className="rounded-lg border border-slate-300 px-3 py-2 text-sm md:col-span-2"
                  value={editForm.data.whatsapp_channel_id}
                  onChange={(event) => editForm.setData('whatsapp_channel_id', event.target.value)}
                >
                  <option value="">Any channel</option>
                  {(channels || []).map((channel) => (
                    <option key={channel.id} value={channel.id}>
                      {channel.name} ({channel.channel_key}){channel.is_default ? ' [default]' : ''}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <div className="mb-2 flex items-center justify-between">
                  <h3 className="text-xs font-bold uppercase tracking-wide text-slate-500">Conditions (optional)</h3>
                  <button
                    type="button"
                    disabled={!canManage}
                    onClick={addEditCondition}
                    className="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                  >
                    Add Condition
                  </button>
                </div>
                <ConditionRows conditions={editConditions} setConditions={setEditConditions} disabled={!canManage} />
              </div>

              <div className="flex flex-wrap gap-2">
                {canManage && (
                  <button
                    type="submit"
                    disabled={editForm.processing}
                    className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                  >
                    {editForm.processing ? 'Saving...' : 'Update Trigger'}
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => {
                    setEditId(null);
                    setEditConditions([emptyCondition()]);
                  }}
                  className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                  Cancel
                </button>
              </div>
            </form>
          </section>
        )}

        <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
          <div className="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700">Recent Events</div>
          <div className="overflow-x-auto">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50">
                <tr>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Time</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Event</th>
                  <th className="px-4 py-3 text-left font-semibold text-slate-600">Payload</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {(recentEvents || []).map((eventItem) => (
                  <tr key={eventItem.id}>
                    <td className="px-4 py-3 text-slate-500">{eventItem.created_at || '-'}</td>
                    <td className="px-4 py-3 font-medium text-slate-800">{eventItem.event_name}</td>
                    <td className="px-4 py-3">
                      <pre className="max-h-28 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-2 text-xs text-slate-600">
                        {JSON.stringify(eventItem.payload || {}, null, 2)}
                      </pre>
                    </td>
                  </tr>
                ))}
                {(!recentEvents || recentEvents.length === 0) && (
                  <tr>
                    <td colSpan={3} className="px-4 py-10 text-center text-slate-500">
                      No events received yet.
                    </td>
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
