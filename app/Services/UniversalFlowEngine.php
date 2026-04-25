<?php

namespace App\Services;

use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\FlowEdge;          // ✅ ADD THIS
use App\Services\WhatsAppService; // ✅ ADD THIS
use Illuminate\Support\Facades\Http;

class UniversalFlowEngine
{
    public function run($executionId, $input = null)
    {
        $execution = FlowExecution::find($executionId);

        if (!$execution) return;

        $node = FlowNode::find($execution->current_node_id);
        $context = $execution->context ?? [];

        if ($input) {
            $context['reply'] = strtolower($input);
        }

        while ($node) {

            \Log::info("Running node: " . $node->type);

            switch ($node->type) {

                case 'message':
                    app(WhatsAppService::class)
                        ->sendText($execution->contact_phone, $node->config['text']);
                    break;

                case 'input':
                    // wait for next message
                    $execution->update([
                        'current_node_id' => $node->id,
                        'context' => $context
                    ]);
                    return;

                case 'condition':
                    $edges = FlowEdge::where('from_node_id', $node->id)->get();

                    foreach ($edges as $edge) {
                        $value = $context[$edge->field] ?? null;

                        if ($value == $edge->value) {
                            $node = FlowNode::find($edge->to_node_id);
                            break; // ✅ FIXED
                        }
                    }

                    continue; // go to next loop iteration
            }

            if (!$node->next_node_id) {
                $execution->update(['status' => 'completed']);
                return;
            }

            $node = FlowNode::find($node->next_node_id);
        }
    }

    private function sendWhatsApp($phone, $message)
    {
        $url = "https://graph.facebook.com/v25.0/" . env('WA_PHONE_ID') . "/messages";

        Http::withToken(env('WA_TOKEN'))->post($url, [
            "messaging_product" => "whatsapp",
            "to" => $phone,
            "type" => "text",
            "text" => [
                "body" => $message
            ]
        ]);
    }
    private function parseVariables($text, $context)
    {
        foreach ($context as $key => $value) {
            $text = str_replace("{{" . $key . "}}", $value, $text);
        }
        return $text;
    }

    private function parsePayload($payload, $context)
    {
        foreach ($payload as $key => $value) {
            foreach ($context as $k => $v) {
                $value = str_replace("{{" . $k . "}}", $v, $value);
            }
            $payload[$key] = $value;
        }
        return $payload;
    }
}
