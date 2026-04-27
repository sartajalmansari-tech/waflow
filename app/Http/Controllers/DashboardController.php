<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        return Inertia::render('Dashboard', [
            'stats' => [
                'flows' => Flow::where('tenant_id', $tenant->id)->count(),
                'contacts' => Contact::where('tenant_id', $tenant->id)->count(),
                'templates' => WhatsAppTemplate::where('tenant_id', $tenant->id)->count(),
                'openConversations' => Conversation::where('tenant_id', $tenant->id)
                    ->where('status', 'open')
                    ->count(),
            ],
            'recentFlows' => Flow::where('tenant_id', $tenant->id)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'name', 'is_active', 'updated_at']),
            'recentContacts' => Contact::where('tenant_id', $tenant->id)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'name', 'phone', 'updated_at']),
        ]);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
