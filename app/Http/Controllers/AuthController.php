<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantApiKeys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(Request $request): Response|RedirectResponse
    {
        $this->ensureLocalDefaultUsers();

        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Login', [
            'status' => session('status'),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $this->ensureLocalDefaultUsers();

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($credentials, (bool) $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Invalid email or password.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        $user = $request->user();
        if ($user?->tenant_id) {
            $request->session()->put('tenant_id', $user->tenant_id);
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function ensureLocalDefaultUsers(): void
    {
        if (!app()->environment('local')) {
            return;
        }

        if (User::query()->exists()) {
            return;
        }

        $tenant = Tenant::query()->first();
        if (!$tenant) {
            $tenant = Tenant::create([
                'name' => 'Test Company',
                'slug' => 'test-company',
                'status' => 'trial',
                'plan' => 'starter',
                'timezone' => 'Asia/Kolkata',
                'locale' => 'en',
                'monthly_message_limit' => 1000,
                'api_key' => (string) Str::uuid(),
                'settings' => [],
                'trial_ends_at' => now()->addDays(14),
            ]);
        }

        if (!$tenant->api_key_hash) {
            TenantApiKeys::fill($tenant);
            $tenant->refresh();
        }

        User::updateOrCreate(
            ['email' => 'admin@waflow.test'],
            [
                'tenant_id' => null,
                'name' => 'Platform Admin',
                'password' => 'password',
                'role' => 'platform_admin',
            ]
        );

        User::updateOrCreate(
            ['email' => 'owner@waflow.test'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Test Owner',
                'password' => 'password',
                'role' => 'owner',
            ]
        );

        User::updateOrCreate(
            ['email' => 'agent@waflow.test'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Test Agent',
                'password' => 'password',
                'role' => 'agent',
            ]
        );
    }
}
