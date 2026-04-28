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
use App\Services\UniversalFlowEngine;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function receive(Request $request)
    {
        $entry = data_get($request->all(), 'entry.0.changes.0.value.messages.0');
        if (!$entry) {
            return response()->json(['status' => 'no message']);
        }

        $tenant = $this->tenant($request);
        if (!$tenant) {
            return response()->json(['message' => 'Tenant not resolved for WhatsApp webhook. Configure the tenant phone number ID.'], 422);
        }

        $phone = (string) data_get($entry, 'from', '');
        $message = trim((string) (
            data_get($entry, 'text.body')
            ?? data_get($entry, 'button.text')
            ?? data_get($entry, 'interactive.button_reply.title')
            ?? data_get($entry, 'interactive.list_reply.title')
            ?? ''
        ));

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
            'message_type' => 'text',
            'delivery_status' => 'received',
            'body' => $message,
            'meta' => [],
        ]);

        $conversation->update([
            'last_message_preview' => $message,
            'last_message_at' => now(),
            'unread_count' => (int) $conversation->unread_count + 1,
        ]);

        $execution = FlowExecution::where('tenant_id', $tenant->id)
            ->where('contact_phone', $phone)
            ->where('status', 'running')
            ->latest()
            ->first();

        $isNewExecution = false;

        if (!$execution) {
            $flow = Flow::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->latest('id')
                ->first();

            if (!$flow) {
                \Log::warning('No active flow found for inbound WhatsApp message', [
                    'tenant_id' => $tenant->id,
                    'phone' => $phone,
                ]);

                return response()->json(['status' => 'no active flow']);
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

                return response()->json(['status' => 'no start node']);
            }

            $execution = FlowExecution::create([
                'flow_id' => $flow->id,
                'tenant_id' => $tenant->id,
                'contact_phone' => $phone,
                'current_node_id' => $startNode->id,
                'status' => 'running',
                'context' => [],
            ]);

            $isNewExecution = true;
        }

        app(UniversalFlowEngine::class)->run(
            $execution->id,
            $isNewExecution ? null : ($message !== '' ? $message : null)
        );

        return response()->json(['status' => 'received']);
    }

    public function verify(Request $request)
    {
        $verifyToken = (string) $request->get('hub_verify_token', '');
        $tenant = Tenant::where('webhook_verify_token', $verifyToken)->first();

        if ($tenant || ($verifyToken !== '' && $verifyToken === env('WA_VERIFY_TOKEN'))) {
            return response($request->get('hub_challenge'), 200);
        }

        return response('Invalid token', 403);
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
