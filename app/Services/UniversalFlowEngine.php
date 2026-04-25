<?php

namespace App\Services;

use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\FlowEdge;          // ✅ ADD THIS
use App\Services\WhatsAppService; // ✅ ADD THIS
use Illuminate\Support\Facades\Http;

class UniversalFlowEngine
{
    public function run($executionId, $incomingMessage = null)
    {
        $execution = FlowExecution::find($executionId);
        if (!$execution) return;

        $node = FlowNode::find($execution->current_node_id);
        if (!$node) return;

        $context = $execution->context ?? [];

        switch ($node->type) {

            case 'message':
                $text = $this->parseVariables($node->config['text'], $context);

                $this->sendWhatsApp($execution->contact_phone, $text);

                $execution->current_node_id = $node->next_node_id;
                $execution->save();
                break;

            case 'input':
                if ($incomingMessage) {
                    $context[$node->config['key']] = $incomingMessage;

                    $execution->context = $context;
                    $execution->current_node_id = $node->next_node_id;
                    $execution->save();
                } else {
                    return;
                }
                break;

            case 'condition':
                $value = $context[$node->config['key']] ?? null;

                if ($value == $node->config['value']) {
                    $execution->current_node_id = $node->config['true_node'];
                } else {
                    $execution->current_node_id = $node->config['false_node'];
                }

                $execution->save();
                break;

            case 'api':
                $url = $node->config['url'];
                $method = $node->config['method'] ?? 'POST';

                $payload = $this->parsePayload($node->config['body'], $context);

                Http::$method($url, $payload);

                $execution->current_node_id = $node->next_node_id;
                $execution->save();
                break;
        }

        $this->run($execution->id);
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
