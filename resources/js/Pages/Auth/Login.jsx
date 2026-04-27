import React from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { LockClosedIcon } from '@heroicons/react/24/outline';

export default function Login() {
  const { props } = usePage();
  const errors = props.errors || {};
  const form = useForm({
    email: 'admin@waflow.test',
    password: 'password',
    remember: true,
  });

  const submit = (event) => {
    event.preventDefault();
    form.post('/login');
  };

  return (
    <div className="grid min-h-screen bg-slate-950 text-white lg:grid-cols-[minmax(0,1fr)_520px]">
      <Head title="Login" />

      <section className="hidden min-h-screen bg-[radial-gradient(circle_at_top_left,#155e75_0,#0f172a_38%,#020617_100%)] p-10 lg:flex lg:flex-col lg:justify-between">
        <div className="flex items-center gap-3">
          <div className="grid h-11 w-11 place-items-center rounded-lg bg-cyan-400 text-sm font-black text-slate-950">
            WF
          </div>
          <div>
            <div className="text-lg font-black">WaFlow Cloud</div>
            <div className="text-sm text-slate-300">SaaS operations console</div>
          </div>
        </div>

        <div className="max-w-xl">
          <div className="mb-4 inline-flex rounded-full border border-cyan-300/30 bg-cyan-300/10 px-3 py-1 text-xs font-bold text-cyan-100">
            Multi-tenant WhatsApp automation
          </div>
          <h1 className="text-5xl font-black tracking-tight">Run inbox, flows, team, and API security from one console.</h1>
          <p className="mt-5 text-base leading-7 text-slate-300">
            Tenant isolation, role permissions, WhatsApp credentials, and test data are ready for your live checks.
          </p>
        </div>
      </section>

      <main className="flex min-h-screen items-center justify-center bg-white px-5 text-slate-950">
        <div className="w-full max-w-sm">
          <div className="mb-8 lg:hidden">
            <div className="grid h-11 w-11 place-items-center rounded-lg bg-slate-900 text-sm font-black text-white">
              WF
            </div>
          </div>

          <div className="mb-6">
            <div className="mb-3 grid h-11 w-11 place-items-center rounded-lg bg-slate-100 text-slate-700">
              <LockClosedIcon className="h-5 w-5" />
            </div>
            <h2 className="text-2xl font-black tracking-tight">Sign in</h2>
            <p className="mt-1 text-sm text-slate-500">Use your WaFlow account to continue.</p>
          </div>

          {errors.email && (
            <div className="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700">
              {errors.email}
            </div>
          )}

          <form onSubmit={submit} className="space-y-4">
            <label className="block">
              <span className="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">
                Email
              </span>
              <input
                type="email"
                value={form.data.email}
                onChange={(event) => form.setData('email', event.target.value)}
                className="h-11 w-full rounded-lg border border-slate-300 px-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100"
              />
            </label>

            <label className="block">
              <span className="mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">
                Password
              </span>
              <input
                type="password"
                value={form.data.password}
                onChange={(event) => form.setData('password', event.target.value)}
                className="h-11 w-full rounded-lg border border-slate-300 px-3 text-sm outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-100"
              />
            </label>

            <label className="flex items-center gap-2 text-sm font-medium text-slate-600">
              <input
                type="checkbox"
                checked={form.data.remember}
                onChange={(event) => form.setData('remember', event.target.checked)}
                className="h-4 w-4 rounded border-slate-300 text-cyan-600"
              />
              Remember me
            </label>

            <button
              type="submit"
              disabled={form.processing}
              className="h-11 w-full rounded-lg bg-slate-900 px-4 text-sm font-bold text-white transition hover:bg-slate-800 disabled:opacity-60"
            >
              {form.processing ? 'Signing in...' : 'Sign in'}
            </button>
          </form>

          <div className="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
            Test login: admin@waflow.test / password
          </div>
        </div>
      </main>
    </div>
  );
}
