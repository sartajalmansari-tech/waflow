<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flow;
use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\MessageLog;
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
            'tenant_id' => 1,
            'phone' => $phone,
            'message' => $message,
            'direction' => 'inbound',
        ]);

        $execution = FlowExecution::where('contact_phone', $phone)
            ->where('status', 'running')
            ->latest()
            ->first();

        $isNewExecution = false;

        if (!$execution) {
            $flow = Flow::where('tenant_id', 1)
                ->where('is_active', true)
                ->latest('id')
                ->first();

            if (!$flow) {
                \Log::warning('No active flow found for inbound WhatsApp message', ['phone' => $phone]);
                return response()->json(['status' => 'no active flow']);
            }

            $startNode = FlowNode::where('flow_id', $flow->id)
                ->where('type', 'start')
                ->first();

            if (!$startNode) {
                \Log::warning('No start node found for active flow', [
                    'phone' => $phone,
                    'flow_id' => $flow->id,
                ]);
                return response()->json(['status' => 'no start node']);
            }

            $execution = FlowExecution::create([
                'flow_id' => $flow->id,
                'tenant_id' => 1,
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
        if ($request->get('hub_verify_token') === env('WA_VERIFY_TOKEN')) {
            return response($request->get('hub_challenge'), 200);
        }

        return response('Invalid token', 403);
    }
}
