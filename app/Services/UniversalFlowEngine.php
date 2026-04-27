<?php

namespace App\Services;

use App\Models\FlowEdge;
use App\Models\FlowExecution;
use App\Models\FlowNode;

class UniversalFlowEngine
{
    public function run($executionId, $input = null): void
    {
        $execution = FlowExecution::find($executionId);
        if (!$execution) {
            return;
        }

        $node = FlowNode::find($execution->current_node_id);
        if (!$node) {
            $execution->update(['status' => 'completed']);
            return;
        }

        $context = is_array($execution->context) ? $execution->context : [];
        $normalizedInput = $this->normalizeInput($input);

        // Consume inbound input only if execution was waiting on an input node.
        $canConsumeInput = $normalizedInput !== null && $node->type === 'input';
        $inputConsumed = false;

        while ($node) {
            \Log::info('Running node', [
                'execution_id' => $execution->id,
                'node_id' => $node->id,
                'type' => $node->type,
            ]);

            $nextNode = null;

            switch ($node->type) {
                case 'start':
                    $nextNode = $node->next_node_id;
                    break;

                case 'message':
                    $text = (string) data_get($node->config, 'text', '');

                    if ($text !== '') {
                        $result = app(WhatsAppService::class)->sendText(
                            $execution->contact_phone,
                            $this->parseVariables($text, $context),
                            $execution->tenant
                        );

                        if (!($result['ok'] ?? false)) {
                            \Log::warning('Flow WhatsApp message failed', [
                                'execution_id' => $execution->id,
                                'tenant_id' => $execution->tenant_id,
                                'node_id' => $node->id,
                                'error' => $result['error'] ?? null,
                            ]);
                        }
                    }

                    $nextNode = $node->next_node_id;
                    break;

                case 'input':
                    if (!$canConsumeInput || $inputConsumed) {
                        // Wait for next user reply.
                        $execution->update([
                            'current_node_id' => $node->id,
                            'context' => $context,
                            'status' => 'running',
                        ]);
                        return;
                    }

                    $key = (string) data_get($node->config, 'key', 'reply');
                    $context[$key] = $normalizedInput;
                    $context['reply'] = $normalizedInput;
                    $inputConsumed = true;
                    $nextNode = $node->next_node_id;
                    break;

                case 'condition':
                    $edges = FlowEdge::where('from_node_id', $node->id)
                        ->orderBy('id')
                        ->get();

                    foreach ($edges as $edge) {
                        if ($this->matchesCondition($edge, $context)) {
                            $nextNode = $edge->to_node_id;
                            break;
                        }
                    }

                    if (!$nextNode) {
                        \Log::warning('No condition matched', [
                            'execution_id' => $execution->id,
                            'node_id' => $node->id,
                            'context' => $context,
                        ]);

                        $execution->update([
                            'current_node_id' => $node->id,
                            'context' => $context,
                            'status' => 'running',
                        ]);
                        return;
                    }

                    break;

                default:
                    \Log::warning('Unknown node type', [
                        'execution_id' => $execution->id,
                        'node_id' => $node->id,
                        'type' => $node->type,
                    ]);

                    $execution->update([
                        'current_node_id' => $node->id,
                        'context' => $context,
                        'status' => 'running',
                    ]);
                    return;
            }

            if (!$nextNode) {
                $execution->update([
                    'current_node_id' => $node->id,
                    'context' => $context,
                    'status' => 'completed',
                ]);
                return;
            }

            $execution->update([
                'current_node_id' => $nextNode,
                'context' => $context,
                'status' => 'running',
            ]);

            $node = FlowNode::find($nextNode);
        }
    }

    private function normalizeInput($input): ?string
    {
        if ($input === null) {
            return null;
        }

        $value = strtolower(trim((string) $input));

        return $value === '' ? null : $value;
    }

    private function matchesCondition(FlowEdge $edge, array $context): bool
    {
        $field = (string) ($edge->field ?: 'reply');
        $actual = strtolower(trim((string) ($context[$field] ?? '')));
        $expected = strtolower(trim((string) ($edge->value ?? '')));
        $operator = strtolower(trim((string) ($edge->operator ?? '=')));

        return match ($operator) {
            '=', '==' => $actual === $expected,
            '!=', '<>' => $actual !== $expected,
            'contains' => $expected !== '' && str_contains($actual, $expected),
            '>' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            '<' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            '>=' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            '<=' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            default => false,
        };
    }

    private function parseVariables(string $text, array $context): string
    {
        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $text = str_replace('{{' . $key . '}}', (string) $value, $text);
            }
        }

        return $text;
    }
}
