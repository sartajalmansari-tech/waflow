<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Flow;
use App\Models\FlowExecution;
use App\Models\MessageLog;
use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $monthStart = CarbonImmutable::now()->startOfMonth();
        $messageUsage = MessageLog::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', $monthStart)
            ->count();

        return Inertia::render('Dashboard', [
            'stats' => [
                'flows' => Flow::where('tenant_id', $tenant->id)->count(),
                'contacts' => Contact::where('tenant_id', $tenant->id)->count(),
                'templates' => WhatsAppTemplate::where('tenant_id', $tenant->id)->count(),
                'openConversations' => Conversation::where('tenant_id', $tenant->id)
                    ->where('status', 'open')
                    ->count(),
                'runningExecutions' => FlowExecution::where('tenant_id', $tenant->id)
                    ->where('status', 'running')
                    ->count(),
            ],
            'tenantSummary' => [
                'plan' => $tenant->plan ?? 'starter',
                'status' => $tenant->status ?? 'trial',
                'messageLimit' => (int) ($tenant->monthly_message_limit ?: 0),
                'messagesUsed' => $messageUsage,
                'usagePercent' => $tenant->monthly_message_limit
                    ? min(100, round(($messageUsage / $tenant->monthly_message_limit) * 100))
                    : 0,
                'trialEndsAt' => optional($tenant->trial_ends_at)->toDateString(),
            ],
            'recentFlows' => Flow::where('tenant_id', $tenant->id)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'name', 'is_active', 'updated_at']),
            'recentContacts' => Contact::where('tenant_id', $tenant->id)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'name', 'phone', 'updated_at']),
            'recentConversations' => Conversation::with('contact')
                ->where('tenant_id', $tenant->id)
                ->latest('last_message_at')
                ->latest('updated_at')
                ->limit(5)
                ->get()
                ->map(fn (Conversation $conversation) => [
                    'id' => $conversation->id,
                    'name' => $conversation->contact?->name,
                    'phone' => $conversation->phone,
                    'status' => $conversation->status,
                    'last_message_preview' => $conversation->last_message_preview,
                    'last_message_at' => optional($conversation->last_message_at)->toDateTimeString(),
                ]),
        ]);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
