<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Flow;
use App\Models\FlowTrigger;
use App\Models\Tenant;
use App\Models\WhatsAppChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    private const ALLOWED_OPERATORS = [
        '=',
        '==',
        '!=',
        '<>',
        'contains',
        'starts_with',
        'ends_with',
        'in',
        'not_in',
        'regex',
        '>',
        '<',
        '>=',
        '<=',
        'exists',
        'not_exists',
        'empty',
        'not_empty',
    ];

    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        $flows = Flow::where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(fn (Flow $flow) => [
                'id' => $flow->id,
                'name' => $flow->name,
                'is_active' => (bool) $flow->is_active,
            ])
            ->values();

        $triggers = FlowTrigger::with('flow:id,name', 'whatsAppChannel:id,name,channel_key')
            ->where('tenant_id', $tenant->id)
            ->orderBy('event_name')
            ->orderBy('id')
            ->get()
            ->map(fn (FlowTrigger $trigger) => [
                'id' => $trigger->id,
                'event_name' => $trigger->event_name,
                'flow_id' => $trigger->flow_id,
                'flow_name' => $trigger->flow?->name,
                'whatsapp_channel_id' => $trigger->whatsapp_channel_id,
                'whatsapp_channel_name' => optional($trigger->whatsAppChannel)->name,
                'whatsapp_channel_key' => optional($trigger->whatsAppChannel)->channel_key,
                'conditions' => is_array($trigger->conditions) ? $trigger->conditions : [],
            ])
            ->values();
        $channels = WhatsAppChannel::where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'channel_key', 'is_default'])
            ->map(fn (WhatsAppChannel $channel) => [
                'id' => $channel->id,
                'name' => $channel->name,
                'channel_key' => $channel->channel_key,
                'is_default' => (bool) $channel->is_default,
            ])
            ->values();

        $recentEvents = Event::where('tenant_id', $tenant->id)
            ->latest('id')
            ->limit(30)
            ->get(['id', 'event_name', 'payload', 'created_at'])
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'event_name' => $event->event_name,
                'payload' => $event->payload,
                'created_at' => optional($event->created_at)->toDateTimeString(),
            ])
            ->values();

        $inboundFallback = (string) data_get($tenant->settings, 'inbound_fallback', 'free_chat');

        return Inertia::render('Events/Index', [
            'flows' => $flows,
            'triggers' => $triggers,
            'recentEvents' => $recentEvents,
            'eventEndpoint' => url('/api/events'),
            'channels' => $channels,
            'inboundFallback' => in_array($inboundFallback, ['free_chat', 'auto_latest_flow'], true)
                ? $inboundFallback
                : 'free_chat',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'event_name' => 'required|string|max:255',
            'flow_id' => 'required|integer',
            'whatsapp_channel_id' => 'nullable|integer',
            'conditions' => 'nullable',
        ]);

        $flow = Flow::where('tenant_id', $tenant->id)->find($data['flow_id']);
        if (!$flow) {
            return back()->withErrors([
                'flow_id' => 'Selected flow is not available for this tenant.',
            ]);
        }

        $channelId = $this->validateChannel($tenant->id, $data['whatsapp_channel_id'] ?? null);
        if (($data['whatsapp_channel_id'] ?? null) !== null && $channelId === null) {
            return back()->withErrors([
                'whatsapp_channel_id' => 'Selected WhatsApp channel is not available for this tenant.',
            ]);
        }

        FlowTrigger::create([
            'tenant_id' => $tenant->id,
            'event_name' => trim($data['event_name']),
            'flow_id' => $flow->id,
            'whatsapp_channel_id' => $channelId,
            'conditions' => $this->normalizeConditions($data['conditions'] ?? []),
        ]);

        return back()->with('success', 'Event trigger created.');
    }

    public function update(Request $request, FlowTrigger $trigger): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($trigger->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'event_name' => 'required|string|max:255',
            'flow_id' => 'required|integer',
            'whatsapp_channel_id' => 'nullable|integer',
            'conditions' => 'nullable',
        ]);

        $flow = Flow::where('tenant_id', $tenant->id)->find($data['flow_id']);
        if (!$flow) {
            return back()->withErrors([
                'flow_id' => 'Selected flow is not available for this tenant.',
            ]);
        }

        $channelId = $this->validateChannel($tenant->id, $data['whatsapp_channel_id'] ?? null);
        if (($data['whatsapp_channel_id'] ?? null) !== null && $channelId === null) {
            return back()->withErrors([
                'whatsapp_channel_id' => 'Selected WhatsApp channel is not available for this tenant.',
            ]);
        }

        $trigger->update([
            'event_name' => trim($data['event_name']),
            'flow_id' => $flow->id,
            'whatsapp_channel_id' => $channelId,
            'conditions' => $this->normalizeConditions($data['conditions'] ?? []),
        ]);

        return back()->with('success', 'Event trigger updated.');
    }

    public function destroy(Request $request, FlowTrigger $trigger): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($trigger->tenant_id !== $tenant->id, 404);

        $trigger->delete();

        return back()->with('success', 'Event trigger deleted.');
    }

    public function updateBehavior(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'inbound_fallback' => 'required|in:free_chat,auto_latest_flow',
        ]);

        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        $settings['inbound_fallback'] = $data['inbound_fallback'];

        $tenant->update(['settings' => $settings]);

        return back()->with('success', 'Inbound fallback behavior updated.');
    }

    private function normalizeConditions(mixed $conditions): array
    {
        if ($conditions === null || $conditions === '') {
            return [];
        }

        if (is_string($conditions)) {
            $decoded = json_decode($conditions, true);
            if (!is_array($decoded)) {
                return [];
            }

            $conditions = $decoded;
        }

        if (!is_array($conditions)) {
            return [];
        }

        $normalized = [];
        foreach ($conditions as $condition) {
            if (!is_array($condition)) {
                continue;
            }

            $field = trim((string) ($condition['field'] ?? ''));
            $operator = strtolower(trim((string) ($condition['operator'] ?? '=')));
            $value = array_key_exists('value', $condition) ? (string) $condition['value'] : '';

            if ($field === '') {
                continue;
            }

            if (!in_array($operator, self::ALLOWED_OPERATORS, true)) {
                $operator = '=';
            }

            $normalized[] = [
                'field' => $field,
                'operator' => $operator,
                'value' => $value,
            ];
        }

        return $normalized;
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }

    private function validateChannel(int $tenantId, mixed $channelId): ?int
    {
        if ($channelId === null || $channelId === '') {
            return null;
        }

        $id = (int) $channelId;
        if ($id <= 0) {
            return null;
        }

        $exists = WhatsAppChannel::where('tenant_id', $tenantId)
            ->where('id', $id)
            ->exists();

        return $exists ? $id : null;
    }
}
