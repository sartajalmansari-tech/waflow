<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flow;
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
            'event' => 'nullable|string|max:255',
            'flow_id' => 'nullable|integer',
            'flow_name' => 'nullable|string|max:255',
            'data' => 'nullable|array',
        ]);

        $payload = $data['data'] ?? [];

        if (!empty($data['flow_name']) && empty($data['flow_id'])) {
            $flow = Flow::where('tenant_id', $tenant->id)
                ->where('name', $data['flow_name'])
                ->first();

            if ($flow) {
                $data['flow_id'] = $flow->id;
            }
        }

        if (!empty($data['flow_id'])) {
            $flow = Flow::where('tenant_id', $tenant->id)->find($data['flow_id']);
            if (!$flow) {
                return response()->json(['message' => 'Flow not found for this tenant.'], 404);
            }

            if (trim((string) data_get($payload, 'phone', '')) === '') {
                return response()->json([
                    'message' => 'data.phone is required when triggering a direct flow.',
                ], 422);
            }

            $payload['flow_id'] = $flow->id;
        }

        $eventName = (string) ($data['event'] ?? (!empty($data['flow_id']) ? 'direct_flow' : 'external_event'));

        $event = Event::create([
            'tenant_id' => $tenant->id,
            'event_name' => $eventName,
            'payload' => $payload,
        ]);

        $matchedFlows = app(TriggerService::class)->handle($event);

        return response()->json([
            'status' => $matchedFlows > 0 ? 'ok' : 'no_flow_matched',
            'event_id' => $event->id,
            'event' => $event->event_name,
            'matched_flows' => $matchedFlows,
            'free_chat' => $matchedFlows === 0,
        ]);
    }
}
