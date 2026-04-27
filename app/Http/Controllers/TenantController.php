<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(Request $request): Response
    {
        $currentTenant = $request->attributes->get('tenant');

        return Inertia::render('Tenants/Index', [
            'tenants' => Tenant::orderBy('name')->get([
                'id',
                'name',
                'api_key',
                'created_at',
                'updated_at',
            ]),
            'currentTenantId' => $currentTenant?->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        Tenant::create([
            'name' => $data['name'],
            'api_key' => Str::uuid()->toString(),
        ]);

        return back();
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $tenant->update([
            'name' => $data['name'],
        ]);

        return back();
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $currentTenantId = (int) $request->attributes->get('tenant_id');

        if ($tenant->id === $currentTenantId) {
            return back()->withErrors(['tenant' => 'Current tenant cannot be deleted.']);
        }

        $tenant->delete();

        return back();
    }

    public function switch(Request $request, Tenant $tenant): RedirectResponse
    {
        if ($request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        return back();
    }
}
