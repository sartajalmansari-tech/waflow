import React from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import {
  ArrowPathIcon,
  BeakerIcon,
  BuildingOffice2Icon,
  ChatBubbleLeftRightIcon,
  KeyIcon,
  ServerStackIcon,
} from '@heroicons/react/24/outline';

const PLANS = ['starter', 'growth', 'scale', 'enterprise'];
const STATUSES = ['trial', 'active', 'past_due', 'suspended'];

function can(props, permission) {
  const permissions = props.auth?.permissions || [];
  return permissions.includes('*') || permissions.includes(permission);
}

function Field({ label, children }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">
        {label}
      </span>
      {children}
    </label>
  );
}

function TextInput(props) {
  return (
    <input
      {...props}
      className="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 outline-none transition focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100 disabled:bg-slate-100"
    />
  );
}

function SelectInput({ children, ...props }) {
  return (
    <select
      {...props}
      className="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 outline-none transition focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100 disabled:bg-slate-100"
    >
      {children}
    </select>
  );
}

function Panel({ icon: Icon, title, children, actions }) {
  return (
    <section className="rounded-lg border border-slate-200 bg-white shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
        <div className="flex items-center gap-2">
          <div className="grid h-9 w-9 place-items-center rounded-lg bg-slate-100 text-slate-700">
            <Icon className="h-5 w-5" />
          </div>
          <h2 className="text-sm font-bold text-slate-900">{title}</h2>
        </div>
        {actions}
      </div>
      <div className="p-4">{children}</div>
    </section>
  );
}

function UsageMeter({ usage }) {
  const percent = usage?.usage_percent || 0;

  return (
    <div>
      <div className="mb-2 flex items-center justify-between text-sm">
        <span className="font-semibold text-slate-700">{usage?.period || 'This month'}</span>
        <span className="text-slate-500">
          {usage?.messages_used || 0} / {usage?.messages_limit || 'unlimited'}
        </span>
      </div>
      <div className="h-2 overflow-hidden rounded-full bg-slate-100">
        <div className="h-full rounded-full bg-cyan-500" style={{ width: `${percent}%` }} />
      </div>
      <div className="mt-3 grid grid-cols-2 gap-3 text-sm">
        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
          <div className="text-xs font-bold uppercase tracking-wide text-slate-500">Inbound</div>
          <div className="mt-1 text-lg font-black text-slate-900">{usage?.inbound || 0}</div>
        </div>
        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3">
          <div className="text-xs font-bold uppercase tracking-wide text-slate-500">Outbound</div>
          <div className="mt-1 text-lg font-black text-slate-900">{usage?.outbound || 0}</div>
        </div>
      </div>
    </div>
  );
}

export default function SettingsIndex({ tenantSettings, usage, endpoints }) {
  const { props } = usePage();
  const canManage = can(props, 'settings.manage');

  const profileForm = useForm({
    name: tenantSettings?.name || '',
    slug: tenantSettings?.slug || '',
    owner_name: tenantSettings?.owner_name || '',
    owner_email: tenantSettings?.owner_email || '',
    billing_email: tenantSettings?.billing_email || '',
    timezone: tenantSettings?.timezone || 'Asia/Kolkata',
    locale: tenantSettings?.locale || 'en',
    plan: tenantSettings?.plan || 'starter',
    status: tenantSettings?.status || 'trial',
    monthly_message_limit: tenantSettings?.monthly_message_limit ?? 1000,
  });

  const messagingForm = useForm({
    whatsapp_business_account_id: tenantSettings?.whatsapp_business_account_id || '',
    whatsapp_phone_id: tenantSettings?.whatsapp_phone_id || '',
    whatsapp_access_token: '',
    webhook_verify_token: tenantSettings?.webhook_verify_token || '',
  });

  const saveProfile = (event) => {
    event.preventDefault();
    profileForm.put('/settings/profile', { preserveScroll: true });
  };

  const saveMessaging = (event) => {
    event.preventDefault();
    messagingForm.put('/settings/messaging', {
      preserveScroll: true,
      onSuccess: () => messagingForm.reset('whatsapp_access_token'),
    });
  };

  const regenerateApiKey = () => {
    if (!window.confirm('Regenerate API key for this tenant?')) return;
    router.post('/settings/api-key/regenerate', {}, { preserveScroll: true });
  };

  const installDemo = () => {
    router.post('/test-data/install', {}, { preserveScroll: true });
  };

  const verifyMessaging = () => {
    router.post('/settings/messaging/verify', {}, { preserveScroll: true });
  };

  return (
    <AppLayout title="Workspace Settings" subtitle="Tenant profile, WhatsApp channel, API access, and test data">
      <Head title="Settings" />

      <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div className="space-y-5">
          <Panel icon={BuildingOffice2Icon} title="Tenant Profile">
            <form onSubmit={saveProfile} className="grid gap-4 md:grid-cols-2">
              <Field label="Company">
                <TextInput disabled={!canManage} value={profileForm.data.name} onChange={(event) => profileForm.setData('name', event.target.value)} />
              </Field>
              <Field label="Slug">
                <TextInput disabled={!canManage} value={profileForm.data.slug} onChange={(event) => profileForm.setData('slug', event.target.value)} />
              </Field>
              <Field label="Owner Name">
                <TextInput disabled={!canManage} value={profileForm.data.owner_name} onChange={(event) => profileForm.setData('owner_name', event.target.value)} />
              </Field>
              <Field label="Owner Email">
                <TextInput disabled={!canManage} type="email" value={profileForm.data.owner_email} onChange={(event) => profileForm.setData('owner_email', event.target.value)} />
              </Field>
              <Field label="Billing Email">
                <TextInput disabled={!canManage} type="email" value={profileForm.data.billing_email} onChange={(event) => profileForm.setData('billing_email', event.target.value)} />
              </Field>
              <Field label="Timezone">
                <TextInput disabled={!canManage} value={profileForm.data.timezone} onChange={(event) => profileForm.setData('timezone', event.target.value)} />
              </Field>
              <Field label="Locale">
                <TextInput disabled={!canManage} value={profileForm.data.locale} onChange={(event) => profileForm.setData('locale', event.target.value)} />
              </Field>
              <Field label="Message Limit">
                <TextInput disabled={!canManage} type="number" min="0" value={profileForm.data.monthly_message_limit} onChange={(event) => profileForm.setData('monthly_message_limit', event.target.value)} />
              </Field>
              <Field label="Plan">
                <SelectInput disabled={!canManage} value={profileForm.data.plan} onChange={(event) => profileForm.setData('plan', event.target.value)}>
                  {PLANS.map((plan) => <option key={plan} value={plan}>{plan}</option>)}
                </SelectInput>
              </Field>
              <Field label="Status">
                <SelectInput disabled={!canManage} value={profileForm.data.status} onChange={(event) => profileForm.setData('status', event.target.value)}>
                  {STATUSES.map((status) => <option key={status} value={status}>{status}</option>)}
                </SelectInput>
              </Field>
              {canManage && (
                <div className="md:col-span-2">
                  <button type="submit" disabled={profileForm.processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white transition hover:bg-slate-800 disabled:opacity-60">
                    {profileForm.processing ? 'Saving...' : 'Save Profile'}
                  </button>
                </div>
              )}
            </form>
          </Panel>

          <Panel
            icon={ChatBubbleLeftRightIcon}
            title="WhatsApp Channel"
            actions={canManage && (
              <button
                type="button"
                onClick={verifyMessaging}
                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
              >
                <ServerStackIcon className="h-4 w-4" />
                Verify
              </button>
            )}
          >
            <form onSubmit={saveMessaging} className="grid gap-4 md:grid-cols-2">
              <Field label="Business Account ID">
                <TextInput disabled={!canManage} value={messagingForm.data.whatsapp_business_account_id} onChange={(event) => messagingForm.setData('whatsapp_business_account_id', event.target.value)} />
              </Field>
              <Field label="Phone Number ID">
                <TextInput disabled={!canManage} value={messagingForm.data.whatsapp_phone_id} onChange={(event) => messagingForm.setData('whatsapp_phone_id', event.target.value)} />
              </Field>
              <Field label={tenantSettings?.whatsapp_access_token_present ? 'Replace Access Token' : 'Access Token'}>
                <TextInput disabled={!canManage} type="password" value={messagingForm.data.whatsapp_access_token} onChange={(event) => messagingForm.setData('whatsapp_access_token', event.target.value)} placeholder={tenantSettings?.whatsapp_access_token_present ? 'Token saved' : ''} />
              </Field>
              <Field label="Webhook Verify Token">
                <TextInput disabled={!canManage} value={messagingForm.data.webhook_verify_token} onChange={(event) => messagingForm.setData('webhook_verify_token', event.target.value)} />
              </Field>
              {canManage && (
                <div className="md:col-span-2">
                  <button type="submit" disabled={messagingForm.processing} className="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white transition hover:bg-slate-800 disabled:opacity-60">
                    {messagingForm.processing ? 'Saving...' : 'Save WhatsApp Settings'}
                  </button>
                </div>
              )}
            </form>
          </Panel>
        </div>

        <aside className="space-y-5">
          <Panel icon={ServerStackIcon} title="Usage">
            <UsageMeter usage={usage} />
          </Panel>

          <Panel icon={KeyIcon} title="API Security" actions={canManage && (
            <button type="button" onClick={regenerateApiKey} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-50">
              <ArrowPathIcon className="h-4 w-4" />
              Rotate
            </button>
          )}>
            <div className="space-y-3">
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Current Prefix</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{tenantSettings?.api_key_prefix || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Last Used</div>
                <div className="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">{tenantSettings?.api_key_last_used_at || 'Never'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Events Endpoint</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.events || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Webhook Endpoint</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.whatsapp_webhook || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Verify Endpoint</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.whatsapp_verify || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Ticket Create API</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.service_ticket_create || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Slots API</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.service_slots || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Technician Response API</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.technician_response || '-'}</div>
              </div>
              <div>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Complete with OTP API</div>
                <div className="break-all rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-700">{endpoints?.complete_with_otp || '-'}</div>
              </div>
            </div>
          </Panel>

          {can(props, 'demo.manage') && (
            <Panel icon={BeakerIcon} title="Test Data">
              <button type="button" onClick={installDemo} className="w-full rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-cyan-700">
                Install Demo Flow and Data
              </button>
            </Panel>
          )}
        </aside>
      </div>
    </AppLayout>
  );
}
