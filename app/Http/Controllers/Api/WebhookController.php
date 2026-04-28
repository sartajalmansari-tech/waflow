<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Flow;
use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\MessageLog;
use App\Models\Tenant;
use App\Models\WhatsAppChannel;
use App\Services\UniversalFlowEngine;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function receive(Request $request)
    {
        $value = data_get($request->all(), 'entry.0.changes.0.value');
        if (!is_array($value)) {
            return response()->json(['status' => 'no message']);
        }

        $tenant = $this->tenant($request);
        if (!$tenant) {
            return response()->json(['message' => 'Tenant not resolved for WhatsApp webhook. Configure the tenant phone number ID.'], 422);
        }
        $incomingChannel = $this->incomingChannel($request, $tenant);
        $incomingChannelId = $incomingChannel?->id;

        $statuses = data_get($value, 'statuses', []);
        if (is_array($statuses) && $statuses !== []) {
            $this->handleStatusUpdates($tenant, $statuses);

            return response()->json(['status' => 'status_updates_processed']);
        }

        $entry = data_get($value, 'messages.0');
        if (!$entry) {
            return response()->json(['status' => 'no message']);
        }

        $phone = (string) data_get($entry, 'from', '');
        $messageType = (string) data_get($entry, 'type', 'text');
        $providerMessageId = trim((string) data_get($entry, 'id', ''));
        $message = trim((string) (
            data_get($entry, 'text.body')
            ?? data_get($entry, 'button.text')
            ?? data_get($entry, 'interactive.button_reply.title')
            ?? data_get($entry, 'interactive.list_reply.title')
            ?? data_get($entry, 'interactive.nfm_reply.response_json')
            ?? ''
        ));
        $buttonPayload = (string) (
            data_get($entry, 'interactive.button_reply.id')
            ?? data_get($entry, 'interactive.list_reply.id')
            ?? data_get($entry, 'button.payload')
            ?? ''
        );

        if ($phone === '') {
            return response()->json(['status' => 'no phone']);
        }

        MessageLog::create([
            'tenant_id' => $tenant->id,
            'phone' => $phone,
            'message' => $message,
            'direction' => 'inbound',
        ]);

        $contact = Contact::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone' => $phone,
            ],
            [
                'name' => null,
                'meta' => [],
            ]
        );

        $conversation = Conversation::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone' => $phone,
                'channel' => 'whatsapp',
                'whatsapp_channel_id' => $incomingChannelId,
            ],
            [
                'contact_id' => $contact->id,
                'status' => 'open',
                'unread_count' => 0,
            ]
        );

        ConversationMessage::create([
            'tenant_id' => $tenant->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'phone' => $phone,
            'direction' => 'inbound',
            'message_type' => $messageType ?: 'text',
            'whatsapp_channel_id' => $incomingChannelId,
            'provider_message_id' => $providerMessageId !== '' ? $providerMessageId : null,
            'delivery_status' => 'received',
            'body' => $message,
            'meta' => [
                'source' => 'webhook',
                'channel_id' => $incomingChannelId,
                'channel_key' => $incomingChannel?->channel_key,
                'wa_message_type' => $messageType,
                'button_payload' => $buttonPayload !== '' ? $buttonPayload : null,
                'raw' => $entry,
            ],
        ]);

        $conversation->update([
            'last_message_preview' => $message,
            'last_message_at' => now(),
            'unread_count' => (int) $conversation->unread_count + 1,
        ]);

        $execution = FlowExecution::where('tenant_id', $tenant->id)
            ->where('contact_phone', $phone)
            ->when(
                $incomingChannelId,
                fn ($query) => $query->where('whatsapp_channel_id', $incomingChannelId),
                fn ($query) => $query->whereNull('whatsapp_channel_id')
            )
            ->where('status', 'running')
            ->latest()
            ->first();
        if (!$execution && !$incomingChannelId) {
            $execution = FlowExecution::where('tenant_id', $tenant->id)
                ->where('contact_phone', $phone)
                ->where('status', 'running')
                ->latest()
                ->first();
        }

        $isNewExecution = false;
        $startedFromInboundTrigger = false;

        if (!$execution) {
            $eventPayload = [
                'phone' => $phone,
                'message' => $message,
                'type' => $messageType,
                'channel_id' => $incomingChannelId,
                'channel_key' => $incomingChannel?->channel_key,
                'channel_phone_id' => $incomingChannel?->whatsapp_phone_id
                    ?: data_get($value, 'metadata.phone_number_id'),
                'button_payload' => $buttonPayload !== '' ? $buttonPayload : null,
            ];

            $triggerExecutions = app(\App\Services\TriggerService::class)
                ->startByEvent($tenant->id, 'whatsapp_inbound', $eventPayload, false);

            if (count($triggerExecutions) > 0) {
                $execution = $triggerExecutions[0];
                $isNewExecution = true;
                $startedFromInboundTrigger = true;
            } else {
                if (!$this->useAutoLatestFlowFallback($tenant)) {
                    return response()->json(['status' => 'free_chat']);
                }

                $flow = Flow::where('tenant_id', $tenant->id)
                    ->where('is_active', 1)
                    ->when(
                        $incomingChannelId,
                        fn ($query) => $query->where('default_whatsapp_channel_id', $incomingChannelId)
                    )
                    ->latest('id')
                    ->first();

                if (!$flow && $incomingChannelId) {
                    $flow = Flow::where('tenant_id', $tenant->id)
                        ->where('is_active', 1)
                        ->latest('id')
                        ->first();
                }

                if (!$flow) {
                    \Log::warning('No active flow found for inbound WhatsApp message', [
                        'tenant_id' => $tenant->id,
                        'phone' => $phone,
                    ]);

                    return response()->json(['status' => 'free_chat']);
                }

                $startNode = FlowNode::where('flow_id', $flow->id)
                    ->where('type', 'start')
                    ->first();

                if (!$startNode) {
                    \Log::warning('No start node found for active flow', [
                        'tenant_id' => $tenant->id,
                        'phone' => $phone,
                        'flow_id' => $flow->id,
                    ]);

                    return response()->json(['status' => 'free_chat']);
                }

                $execution = FlowExecution::create([
                    'flow_id' => $flow->id,
                    'tenant_id' => $tenant->id,
                    'whatsapp_channel_id' => $incomingChannelId,
                    'contact_phone' => $phone,
                    'current_node_id' => $startNode->id,
                    'status' => 'running',
                    'context' => array_filter([
                        'channel_id' => $incomingChannelId,
                        'channel_key' => $incomingChannel?->channel_key,
                        'channel_phone_id' => $incomingChannel?->whatsapp_phone_id,
                    ], fn ($value) => $value !== null && $value !== ''),
                ]);

                $isNewExecution = true;
            }
        }

        if ($startedFromInboundTrigger) {
            return response()->json(['status' => 'received']);
        }

        app(UniversalFlowEngine::class)->run(
            $execution->id,
            $isNewExecution ? null : (($message !== '' || $buttonPayload !== '') ? [
                'raw' => $message,
                'text' => $message,
                'type' => $messageType ?: 'text',
                'payload' => [
                    'button_payload' => $buttonPayload !== '' ? $buttonPayload : null,
                    'entry' => $entry,
                ],
            ] : null)
        );

        return response()->json(['status' => 'received']);
    }

    public function verify(Request $request)
    {
        $verifyToken = (string) $request->get('hub_verify_token', '');
        $tenant = Tenant::where('webhook_verify_token', $verifyToken)->first();
        $channel = WhatsAppChannel::where('webhook_verify_token', $verifyToken)->first();

        if ($tenant || $channel || ($verifyToken !== '' && $verifyToken === env('WA_VERIFY_TOKEN'))) {
            return response($request->get('hub_challenge'), 200);
        }

        return response('Invalid token', 403);
    }

    private function tenant(Request $request): ?Tenant
    {
        return $request->attributes->get('tenant');
    }

    private function incomingChannel(Request $request, Tenant $tenant): ?WhatsAppChannel
    {
        $fromMiddleware = $request->attributes->get('whatsapp_channel');
        if ($fromMiddleware instanceof WhatsAppChannel && (int) $fromMiddleware->tenant_id === (int) $tenant->id) {
            return $fromMiddleware;
        }

        $phoneId = trim((string) data_get($request->all(), 'entry.0.changes.0.value.metadata.phone_number_id', ''));
        if ($phoneId === '') {
            return null;
        }

        return WhatsAppChannel::where('tenant_id', $tenant->id)
            ->where('whatsapp_phone_id', $phoneId)
            ->first();
    }

    private function useAutoLatestFlowFallback(Tenant $tenant): bool
    {
        $fallback = (string) data_get($tenant->settings, 'inbound_fallback', 'free_chat');

        return $fallback === 'auto_latest_flow';
    }

    private function handleStatusUpdates(Tenant $tenant, array $statuses): void
    {
        foreach ($statuses as $statusPayload) {
            if (!is_array($statusPayload)) {
                continue;
            }

            $providerMessageId = trim((string) data_get($statusPayload, 'id', ''));
            if ($providerMessageId === '') {
                continue;
            }

            $statusRaw = strtolower(trim((string) data_get($statusPayload, 'status', '')));
            $deliveryStatus = match ($statusRaw) {
                'sent' => 'sent',
                'delivered' => 'delivered',
                'read' => 'read',
                'failed' => 'failed',
                default => $statusRaw !== '' ? $statusRaw : null,
            };

            if (!$deliveryStatus) {
                continue;
            }

            $message = ConversationMessage::where('tenant_id', $tenant->id)
                ->where('provider_message_id', $providerMessageId)
                ->latest('id')
                ->first();

            if (!$message) {
                continue;
            }

            $meta = is_array($message->meta) ? $message->meta : [];
            $timeline = is_array($meta['status_timeline'] ?? null) ? $meta['status_timeline'] : [];
            $timeline[] = [
                'status' => $deliveryStatus,
                'at' => now()->toDateTimeString(),
                'provider_timestamp' => data_get($statusPayload, 'timestamp'),
            ];

            $meta['status_timeline'] = array_slice($timeline, -20);
            $meta['last_status_event'] = $statusPayload;

            $error = data_get($statusPayload, 'errors.0.title')
                ?: data_get($statusPayload, 'errors.0.message');

            $updates = [
                'delivery_status' => $deliveryStatus,
                'delivery_error' => $deliveryStatus === 'failed' ? (string) $error : null,
                'meta' => $meta,
            ];

            if ($deliveryStatus === 'read') {
                $updates['read_at'] = now();
            }

            $message->update($updates);
        }
    }
}
