<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $isApiRequest = $request->is('api/*');
        $tenant = null;

        $tenantIdFromRequest = $request->integer('tenant');
        if ($tenantIdFromRequest > 0) {
            $tenant = Tenant::find($tenantIdFromRequest);
        }

        if (!$tenant) {
            $tenantKey = $request->header('X-Tenant-Key');
            if ($tenantKey) {
                $tenant = Tenant::where('api_key', $tenantKey)->first();
            }
        }

        if (!$tenant && $request->hasSession()) {
            $tenantIdFromSession = (int) $request->session()->get('tenant_id');
            if ($tenantIdFromSession > 0) {
                $tenant = Tenant::find($tenantIdFromSession);
            }
        }

        if (!$tenant && $isApiRequest) {
            $tenantCount = Tenant::count();

            if ($tenantCount > 1) {
                return response()->json([
                    'message' => 'Tenant context is required. Pass tenant query param or X-Tenant-Key header.',
                ], 422);
            }

            if ($tenantCount === 1) {
                $tenant = Tenant::orderBy('id')->first();
            }
        }

        if (!$tenant) {
            $tenant = Tenant::orderBy('id')->first();
        }

        if (!$tenant) {
            $tenant = Tenant::create([
                'name' => 'Default Company',
                'api_key' => Str::uuid()->toString(),
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        $request->attributes->set('tenant', $tenant);
        $request->attributes->set('tenant_id', $tenant->id);

        return $next($request);
    }
}
