<?php

namespace App\Http\Controllers;

use App\Models\MessageLog;
use App\Models\Tenant;
use App\Services\WhatsAppService;
use App\Support\TenantApiKeys;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);
        $monthStart = CarbonImmutable::now()->startOfMonth();

        $messageUsage = MessageLog::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', $monthStart)
            ->selectRaw('direction, count(*) as total')
            ->groupBy('direction')
            ->pluck('total', 'direction');

        $usedMessages = (int) $messageUsage->sum();
        $messageLimit = (int) ($tenant->monthly_message_limit ?: 0);

        return Inertia::render('Settings/Index', [
            'tenantSettings' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status ?? 'trial',
                'plan' => $tenant->plan ?? 'starter',
                'owner_name' => $tenant->owner_name,
                'owner_email' => $tenant->owner_email,
                'billing_email' => $tenant->billing_email,
                'timezone' => $tenant->timezone ?? 'Asia/Kolkata',
                'locale' => $tenant->locale ?? 'en',
                'monthly_message_limit' => $messageLimit,
                'api_key_prefix' => $tenant->api_key_prefix ?: $tenant->api_key,
                'api_key_last_used_at' => optional($tenant->api_key_last_used_at)->toDateTimeString(),
                'whatsapp_business_account_id' => $tenant->whatsapp_business_account_id,
                'whatsapp_phone_id' => $tenant->whatsapp_phone_id,
                'whatsapp_access_token_present' => filled($tenant->whatsapp_access_token),
                'webhook_verify_token' => $tenant->webhook_verify_token,
                'trial_ends_at' => optional($tenant->trial_ends_at)->toDateString(),
            ],
            'usage' => [
                'period' => $monthStart->format('M Y'),
                'messages_used' => $usedMessages,
                'messages_limit' => $messageLimit,
                'usage_percent' => $messageLimit > 0
                    ? min(100, round(($usedMessages / $messageLimit) * 100))
                    : 0,
                'inbound' => (int) ($messageUsage['inbound'] ?? 0),
                'outbound' => (int) ($messageUsage['outbound'] ?? 0),
            ],
            'endpoints' => [
                'events' => url('/api/events'),
                'whatsapp_webhook' => url('/api/webhook/whatsapp'),
                'whatsapp_verify' => url('/settings/messaging/verify'),
                'service_ticket_create' => url('/api/service-desk/tickets'),
                'service_slots' => url('/api/service-desk/slots'),
                'technician_response' => url('/api/service-desk/technician-response'),
                'complete_with_otp' => url('/api/service-desk/complete-with-otp'),
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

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
            'timezone' => 'required|string|max:80',
            'locale' => 'required|string|max:10',
            'plan' => 'required|in:starter,growth,scale,enterprise',
            'status' => 'required|in:trial,active,past_due,suspended',
            'monthly_message_limit' => 'required|integer|min:0|max:100000000',
        ]);

        $tenant->update([
            'name' => $data['name'],
            'slug' => $this->resolveSlug($data['slug'] ?? $data['name'], $tenant->id),
            'owner_name' => $data['owner_name'] ?? null,
            'owner_email' => $data['owner_email'] ?? null,
            'billing_email' => $data['billing_email'] ?? null,
            'timezone' => $data['timezone'],
            'locale' => $data['locale'],
            'plan' => $data['plan'],
            'status' => $data['status'],
            'monthly_message_limit' => $data['monthly_message_limit'],
        ]);

        return back()->with('success', 'Tenant profile updated.');
    }

    public function updateMessaging(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'whatsapp_business_account_id' => 'nullable|string|max:255',
            'whatsapp_phone_id' => 'nullable|string|max:255',
            'whatsapp_access_token' => 'nullable|string|max:10000',
            'webhook_verify_token' => 'nullable|string|max:255',
        ]);

        $updates = [
            'whatsapp_business_account_id' => $data['whatsapp_business_account_id'] ?? null,
            'whatsapp_phone_id' => $data['whatsapp_phone_id'] ?? null,
            'webhook_verify_token' => $data['webhook_verify_token'] ?? null,
        ];

        if (filled($data['whatsapp_access_token'] ?? null)) {
            $updates['whatsapp_access_token'] = $data['whatsapp_access_token'];
        }

        $tenant->update($updates);

        return back()->with('success', 'WhatsApp channel settings saved.');
    }

    public function regenerateApiKey(Request $request): RedirectResponse
    {
        $key = TenantApiKeys::fill($this->tenant($request));

        return back()
            ->with('success', 'New API key generated. Copy it now; it will not be shown again.')
            ->with('api_key', $key['plain']);
    }

    public function verifyMessaging(Request $request, WhatsAppService $whatsApp): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $result = $whatsApp->verifyCredentials($tenant);

        if (!($result['ok'] ?? false)) {
            return back()->withErrors([
                'whatsapp_verify' => $result['message'] ?? 'Unable to verify WhatsApp credentials.',
            ]);
        }

        $summary = collect([
            'Phone ID: ' . ($result['phone_id'] ?? '-'),
            'Display Number: ' . ($result['display_phone_number'] ?? '-'),
            'Verified Name: ' . ($result['verified_name'] ?? '-'),
        ])->implode(' | ');

        return back()->with('success', 'WhatsApp verified successfully. ' . $summary);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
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
