<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Tenant;
use App\Services\TriggerService;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function receive(Request $request)
    {
        $tenant = $request->attributes->get('tenant');

        $headerTenantKey = $request->header('X-API-KEY');
        if ($headerTenantKey) {
            $tenant = Tenant::where('api_key', $headerTenantKey)->first() ?: $tenant;
        }

        if (!$tenant) {
            return response()->json(['message' => 'Tenant not resolved'], 422);
        }

        $data = $request->validate([
            'event' => 'required|string|max:255',
            'data' => 'nullable|array',
        ]);

        $event = Event::create([
            'tenant_id' => $tenant->id,
            'event_name' => $data['event'],
            'payload' => $data['data'] ?? [],
        ]);

        app(TriggerService::class)->handle($event);

        return response()->json(['status' => 'ok']);
    }
}
