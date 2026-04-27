<?php

namespace App\Http\Middleware;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use App\Support\RolePermissions;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $tenant = $request->attributes->get('tenant');
        $user = $request->user();

        $tenantData = null;
        $counts = [
            'flows' => 0,
            'contacts' => 0,
            'templates' => 0,
            'openConversations' => 0,
        ];

        if ($tenant instanceof Tenant) {
            $tenantData = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'plan' => $tenant->plan,
                'timezone' => $tenant->timezone,
                'monthly_message_limit' => $tenant->monthly_message_limit,
            ];

            $counts = [
                'flows' => Flow::where('tenant_id', $tenant->id)->count(),
                'contacts' => Contact::where('tenant_id', $tenant->id)->count(),
                'templates' => WhatsAppTemplate::where('tenant_id', $tenant->id)->count(),
                'openConversations' => Conversation::where('tenant_id', $tenant->id)
                    ->where('status', 'open')
                    ->count(),
            ];
        }

        $permissions = $user ? RolePermissions::forRole($user->role) : [];

        return array_merge(parent::share($request), [
            'appName' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'tenant_id' => $user->tenant_id,
                    'is_platform_admin' => $user->isPlatformAdmin(),
                ] : null,
                'permissions' => $permissions,
                'roles' => RolePermissions::ROLES,
            ],
            'tenant' => $tenantData,
            'tenants' => $user?->isPlatformAdmin()
                ? Tenant::orderBy('name')->get(['id', 'name'])->toArray()
                : ($tenantData ? [['id' => $tenantData['id'], 'name' => $tenantData['name']]] : []),
            'counts' => $counts,
            'flash' => [
                'success' => $request->session()->get('success'),
                'api_key' => $request->session()->get('api_key'),
            ],
        ]);
    }
}
