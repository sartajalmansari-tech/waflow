<?php

namespace App\Http\Middleware;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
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

        return array_merge(parent::share($request), [
            'appName' => config('app.name'),
            'tenant' => $tenantData,
            'tenants' => Tenant::orderBy('name')
                ->get(['id', 'name'])
                ->toArray(),
            'counts' => $counts,
        ]);
    }
}
