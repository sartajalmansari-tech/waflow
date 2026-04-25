<?php

namespace App\Services;

use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\FlowEdge;
use App\Services\WhatsAppService;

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

            // 👉 DEFAULT next node
            $nextNode = null;

            switch ($node->type) {

                case 'message':
                    app(WhatsAppService::class)
                        ->sendText(
                            $execution->contact_phone,
                            $this->parseVariables($node->config['text'], $context)
                        );

                    $nextNode = $node->next_node_id;
                    break;

                case 'input':
                    // stop flow and wait for next user reply
                    $execution->update([
                        'current_node_id' => $node->id,
                        'context' => $context
                    ]);
                    return;

                case 'condition':
                    $edges = FlowEdge::where('from_node_id', $node->id)->get();

                    foreach ($edges as $edge) {
                        $value = $context[$edge->field] ?? null;

                        if ($value == strtolower($edge->value)) {
                            $nextNode = $edge->to_node_id;
                            break;
                        }
                    }

                    if (!$nextNode) {
                        \Log::warning("No condition matched");
                        return;
                    }

                    break;

                default:
                    return;
            }

            // 👉 END FLOW
            if (!$nextNode) {
                $execution->update(['status' => 'completed']);
                return;
            }

            // 👉 MOVE TO NEXT NODE
            $execution->update([
                'current_node_id' => $nextNode,
                'context' => $context
            ]);

            $node = FlowNode::find($nextNode);
        }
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
