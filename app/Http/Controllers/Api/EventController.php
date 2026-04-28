<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flow;
use App\Models\Event;
use App\Models\WhatsAppChannel;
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
            'channel_id' => 'nullable|integer',
            'channel_key' => 'nullable|string|max:80',
            'channel_phone_id' => 'nullable|string|max:255',
            'data' => 'nullable|array',
        ]);

        $payload = $data['data'] ?? [];
        $resolvedChannel = $this->resolveChannel($tenant->id, $data, $payload);
        if ($resolvedChannel) {
            $payload['channel_id'] = $resolvedChannel->id;
            $payload['channel_key'] = $resolvedChannel->channel_key;
            $payload['channel_phone_id'] = $resolvedChannel->whatsapp_phone_id;
        }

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
            'channel_id' => $payload['channel_id'] ?? null,
            'channel_key' => $payload['channel_key'] ?? null,
            'matched_flows' => $matchedFlows,
            'free_chat' => $matchedFlows === 0,
        ]);
    }

    private function resolveChannel(int $tenantId, array $data, array $payload): ?WhatsAppChannel
    {
        $channelId = (int) ($data['channel_id'] ?? data_get($payload, 'channel_id', 0));
        if ($channelId > 0) {
            return WhatsAppChannel::where('tenant_id', $tenantId)->find($channelId);
        }

        $channelKey = trim((string) ($data['channel_key'] ?? data_get($payload, 'channel_key', '')));
        if ($channelKey !== '') {
            return WhatsAppChannel::where('tenant_id', $tenantId)
                ->where('channel_key', $channelKey)
                ->first();
        }

        $phoneId = trim((string) ($data['channel_phone_id'] ?? data_get($payload, 'channel_phone_id', '')));
        if ($phoneId !== '') {
            return WhatsAppChannel::where('tenant_id', $tenantId)
                ->where('whatsapp_phone_id', $phoneId)
                ->first();
        }

        return null;
    }
}
