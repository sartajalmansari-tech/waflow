<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\WhatsAppChannel;
use App\Support\TenantApiKeys;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->is('api/*')
            ? $this->resolveApiTenant($request)
            : $this->resolveWebTenant($request);

        if ($tenant && $request->hasSession()) {
            $request->session()->put('tenant_id', $tenant->id);
        }

        if ($tenant) {
            $request->attributes->set('tenant', $tenant);
            $request->attributes->set('tenant_id', $tenant->id);
        }

        return $next($request);
    }

    private function resolveWebTenant(Request $request): Tenant
    {
        $user = Auth::user();

        if ($user && !$user->isPlatformAdmin()) {
            $tenant = $user->tenant ?: $this->firstOrCreateTenant();

            if (!$user->tenant_id) {
                $user->forceFill(['tenant_id' => $tenant->id])->save();
            }

            return $tenant;
        }

        if ($user?->isPlatformAdmin()) {
            $tenantIdFromSession = (int) $request->session()->get('tenant_id');

            if ($tenantIdFromSession > 0) {
                $tenant = Tenant::find($tenantIdFromSession);
                if ($tenant) {
                    return $tenant;
                }
            }
        }

        return $this->firstOrCreateTenant();
    }

    private function resolveApiTenant(Request $request): ?Tenant
    {
        if ($request->is('api/webhook/whatsapp') && $request->isMethod('GET')) {
            return null;
        }

        $token = $request->bearerToken()
            ?: $request->header('X-API-KEY')
            ?: $request->header('X-Tenant-Key');

        if ($token) {
            $tenant = TenantApiKeys::resolve($token);

            if ($tenant) {
                $tenant->forceFill(['api_key_last_used_at' => now()])->save();
                $request->attributes->set('api_authenticated', true);
                $channel = $this->resolveApiChannelForTenant($request, $tenant);
                if ($channel) {
                    $request->attributes->set('whatsapp_channel', $channel);
                    $request->attributes->set('whatsapp_channel_id', $channel->id);
                }

                return $tenant;
            }

            return null;
        }

        if ($request->is('api/webhook/whatsapp')) {
            $phoneId = (string) data_get($request->all(), 'entry.0.changes.0.value.metadata.phone_number_id', '');

            if ($phoneId !== '') {
                $channel = WhatsAppChannel::where('whatsapp_phone_id', $phoneId)
                    ->where('is_active', true)
                    ->first();
                if ($channel) {
                    $request->attributes->set('whatsapp_channel', $channel);
                    $request->attributes->set('whatsapp_channel_id', $channel->id);
                    return Tenant::find($channel->tenant_id);
                }

                $tenant = Tenant::where('whatsapp_phone_id', $phoneId)->first();
                if ($tenant) {
                    $fallbackChannel = WhatsAppChannel::where('tenant_id', $tenant->id)
                        ->where('whatsapp_phone_id', $phoneId)
                        ->first();
                    if ($fallbackChannel) {
                        $request->attributes->set('whatsapp_channel', $fallbackChannel);
                        $request->attributes->set('whatsapp_channel_id', $fallbackChannel->id);
                    }

                    return $tenant;
                }
            }

            if (Tenant::count() === 1) {
                return Tenant::query()->first();
            }
        }

        return null;
    }

    private function resolveApiChannelForTenant(Request $request, Tenant $tenant): ?WhatsAppChannel
    {
        $channelId = (int) (
            $request->header('X-Channel-Id')
            ?: $request->input('channel_id')
            ?: data_get($request->input('data', []), 'channel_id', 0)
        );
        if ($channelId > 0) {
            $channel = WhatsAppChannel::where('tenant_id', $tenant->id)->find($channelId);
            if ($channel) {
                return $channel;
            }
        }

        $channelKey = trim((string) (
            $request->header('X-Channel-Key')
            ?: $request->input('channel_key')
            ?: data_get($request->input('data', []), 'channel_key', '')
        ));
        if ($channelKey !== '') {
            $channel = WhatsAppChannel::where('tenant_id', $tenant->id)
                ->where('channel_key', $channelKey)
                ->first();
            if ($channel) {
                return $channel;
            }
        }

        $phoneId = trim((string) (
            $request->header('X-Channel-Phone-Id')
            ?: $request->input('channel_phone_id')
            ?: data_get($request->input('data', []), 'channel_phone_id', '')
        ));
        if ($phoneId !== '') {
            $channel = WhatsAppChannel::where('tenant_id', $tenant->id)
                ->where('whatsapp_phone_id', $phoneId)
                ->first();
            if ($channel) {
                return $channel;
            }
        }

        return null;
    }

    private function firstOrCreateTenant(): Tenant
    {
        $tenant = Tenant::orderBy('id')->first();

        if ($tenant) {
            return $tenant;
        }

        $tenant = Tenant::create([
            'name' => 'Default Company',
            'slug' => 'default-company',
            'status' => 'trial',
            'plan' => 'starter',
            'timezone' => 'Asia/Kolkata',
            'locale' => 'en',
            'monthly_message_limit' => 1000,
            'api_key' => Str::uuid()->toString(),
            'settings' => [],
            'trial_ends_at' => now()->addDays(14),
        ]);

        TenantApiKeys::fill($tenant);

        return $tenant->refresh();
    }
}
