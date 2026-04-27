<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoDataService;
use App\Support\TenantApiKeys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(Request $request): Response
    {
        $currentTenant = $request->attributes->get('tenant');

        return Inertia::render('Tenants/Index', [
            'tenants' => Tenant::withCount(['users', 'flows', 'contacts', 'conversations'])
                ->orderBy('name')
                ->get()
                ->map(fn (Tenant $tenant) => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'status' => $tenant->status,
                    'plan' => $tenant->plan,
                    'owner_name' => $tenant->owner_name,
                    'owner_email' => $tenant->owner_email,
                    'billing_email' => $tenant->billing_email,
                    'monthly_message_limit' => $tenant->monthly_message_limit,
                    'api_key_prefix' => $tenant->api_key_prefix ?: $tenant->api_key,
                    'users_count' => $tenant->users_count,
                    'flows_count' => $tenant->flows_count,
                    'contacts_count' => $tenant->contacts_count,
                    'conversations_count' => $tenant->conversations_count,
                    'created_at' => optional($tenant->created_at)->toDateTimeString(),
                    'updated_at' => optional($tenant->updated_at)->toDateTimeString(),
                ]),
            'currentTenantId' => $currentTenant?->id,
        ]);
    }

    public function store(Request $request, DemoDataService $demoData): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:tenants,slug',
            'owner_name' => 'nullable|string|max:255',
            'owner_email' => 'nullable|email|max:255|unique:users,email',
            'owner_password' => 'nullable|string|min:8|max:255',
            'billing_email' => 'nullable|email|max:255',
            'plan' => 'nullable|in:starter,growth,scale,enterprise',
            'status' => 'nullable|in:trial,active,past_due,suspended',
            'monthly_message_limit' => 'nullable|integer|min:0|max:100000000',
            'install_demo' => 'nullable|boolean',
        ]);

        [$tenant, $apiKey] = DB::transaction(function () use ($data, $demoData) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $this->resolveSlug($data['slug'] ?? $data['name']),
                'owner_name' => $data['owner_name'] ?? null,
                'owner_email' => $data['owner_email'] ?? null,
                'billing_email' => $data['billing_email'] ?? ($data['owner_email'] ?? null),
                'plan' => $data['plan'] ?? 'starter',
                'status' => $data['status'] ?? 'trial',
                'timezone' => 'Asia/Kolkata',
                'locale' => 'en',
                'monthly_message_limit' => $data['monthly_message_limit'] ?? 1000,
                'api_key' => 'pending-' . Str::random(16),
                'settings' => [],
                'trial_ends_at' => now()->addDays(14),
            ]);

            $apiKey = TenantApiKeys::fill($tenant);

            if (!empty($data['owner_email'])) {
                User::create([
                    'tenant_id' => $tenant->id,
                    'name' => $data['owner_name'] ?: 'Owner',
                    'email' => $data['owner_email'],
                    'role' => 'owner',
                    'password' => $data['owner_password'] ?: 'password',
                ]);
            }

            if (!empty($data['install_demo'])) {
                $demoData->install($tenant->refresh());
            }

            return [$tenant->refresh(), $apiKey];
        });

        if ($request->user()?->isPlatformAdmin() && $request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        return back()
            ->with('success', 'Tenant created.')
            ->with('api_key', $apiKey['plain']);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('tenants', 'slug')->ignore($tenant->id),
            ],
            'owner_name' => 'nullable|string|max:255',
            'owner_email' => 'nullable|email|max:255',
            'billing_email' => 'nullable|email|max:255',
            'plan' => 'nullable|in:starter,growth,scale,enterprise',
            'status' => 'nullable|in:trial,active,past_due,suspended',
            'monthly_message_limit' => 'nullable|integer|min:0|max:100000000',
        ]);

        $tenant->update([
            'name' => $data['name'],
            'slug' => $this->resolveSlug($data['slug'] ?? $data['name'], $tenant->id),
            'owner_name' => $data['owner_name'] ?? null,
            'owner_email' => $data['owner_email'] ?? null,
            'billing_email' => $data['billing_email'] ?? null,
            'plan' => $data['plan'] ?? $tenant->plan,
            'status' => $data['status'] ?? $tenant->status,
            'monthly_message_limit' => $data['monthly_message_limit'] ?? $tenant->monthly_message_limit,
        ]);

        return back()->with('success', 'Tenant updated.');
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $currentTenantId = (int) $request->attributes->get('tenant_id');

        if ($tenant->id === $currentTenantId) {
            return back()->withErrors(['tenant' => 'Current tenant cannot be deleted.']);
        }

        if ($tenant->users()->exists() || $tenant->flows()->exists() || $tenant->contacts()->exists()) {
            return back()->withErrors(['tenant' => 'Tenant has data. Suspend it instead of deleting.']);
        }

        $tenant->delete();

        return back()->with('success', 'Tenant deleted.');
    }

    public function switch(Request $request, Tenant $tenant): RedirectResponse
    {
        if (!$request->user()?->isPlatformAdmin() && $request->user()?->tenant_id !== $tenant->id) {
            abort(403);
        }

        if ($request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        return back();
    }

    private function resolveSlug(string $value, ?int $ignoreTenantId = null): string
    {
        $base = str($value)->slug()->toString() ?: 'tenant';
        $slug = $base;
        $counter = 2;

        while (
            Tenant::where('slug', $slug)
                ->when($ignoreTenantId, fn ($query) => $query->where('id', '!=', $ignoreTenantId))
                ->exists()
        ) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
