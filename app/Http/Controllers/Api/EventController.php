<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\TriggerService;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function receive(Request $request)
    {
        $tenant = $request->attributes->get('tenant');

        if (!$tenant) {
            return response()->json(['message' => 'Valid tenant API key is required.'], 401);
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
