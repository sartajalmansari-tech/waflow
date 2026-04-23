<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FlowExecution;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function receive(Request $request)
    {
        $entry = $request->input('entry')[0]['changes'][0]['value']['messages'][0] ?? null;

        if (!$entry) return response()->json(['status' => 'no message']);

        $phone = $entry['from'];
        $message = $entry['text']['body'] ?? '';

        // Save log
        \App\Models\MessageLog::create([
            'tenant_id' => 1,
            'phone' => $phone,
            'message' => $message,
            'direction' => 'inbound'
        ]);

        $execution = \App\Models\FlowExecution::where('contact_phone', $phone)
            ->where('status', 'running')
            ->latest()
            ->first();

        if ($execution) {
            app(\App\Services\UniversalFlowEngine::class)
                ->run($execution->id, $message);
        }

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
