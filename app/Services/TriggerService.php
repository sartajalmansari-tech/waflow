<?php

namespace App\Services;

use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\FlowTrigger;

class TriggerService
{
    public function handle($event): int
    {
        $payload = is_array($event->payload) ? $event->payload : [];
        $forcedFlowId = (int) ($payload['flow_id'] ?? 0);

        if ($forcedFlowId > 0) {
            return $this->runExecution($event->tenant_id, $forcedFlowId, $payload) ? 1 : 0;
        }

        return count($this->startByEvent($event->tenant_id, $event->event_name, $payload, true));
    }

    public function startByEvent(int $tenantId, string $eventName, array $payload = [], bool $runAll = true): array
    {
        $executions = [];

        $triggers = FlowTrigger::where('tenant_id', $tenantId)
            ->where('event_name', $eventName)
            ->orderBy('id')
            ->get();

        foreach ($triggers as $trigger) {
            if (!$this->checkConditions($trigger->conditions, $payload)) {
                continue;
            }

            $execution = $this->runExecution($tenantId, $trigger->flow_id, $payload);
            if ($execution) {
                $executions[] = $execution;
            }

            if (!$runAll) {
                break;
            }
        }

        return $executions;
    }

    private function runExecution(int $tenantId, int $flowId, array $payload): ?FlowExecution
    {
        $startNode = FlowNode::where('flow_id', $flowId)
                ->where('type', 'start')
                ->first();

        if (!$startNode) {
            return null;
        }

        $execution = FlowExecution::create([
            'tenant_id' => $tenantId,
            'flow_id' => $flowId,
            'contact_phone' => (string) data_get($payload, 'phone', ''),
            'current_node_id' => $startNode->id,
            'context' => $payload,
            'status' => 'running',
        ]);

        app(UniversalFlowEngine::class)->run($execution->id, null);

        return $execution;
    }

    private function checkConditions($conditions, array $payload): bool
    {
        if (!$conditions || !is_array($conditions)) {
            return true;
        }

        foreach ($conditions as $condition) {
            $field = $condition['field'] ?? null;
            $operator = strtolower((string) ($condition['operator'] ?? '='));
            $value = (string) ($condition['value'] ?? '');

            if (!$field) {
                continue;
            }

            $actual = data_get($payload, $field);
            $actualString = strtolower(trim((string) ($actual ?? '')));
            $expected = strtolower(trim($value));

            switch ($operator) {
                case '=':
                case '==':
                    if ($actualString !== $expected) {
                        return false;
                    }
                    break;

                case '!=':
                case '<>':
                    if ($actualString === $expected) {
                        return false;
                    }
                    break;

                case '>':
                    if (!is_numeric($actual) || !is_numeric($value) || (float) $actual <= (float) $value) {
                        return false;
                    }
                    break;

                case '<':
                    if (!is_numeric($actual) || !is_numeric($value) || (float) $actual >= (float) $value) {
                        return false;
                    }
                    break;

                case '>=':
                    if (!is_numeric($actual) || !is_numeric($value) || (float) $actual < (float) $value) {
                        return false;
                    }
                    break;

                case '<=':
                    if (!is_numeric($actual) || !is_numeric($value) || (float) $actual > (float) $value) {
                        return false;
                    }
                    break;

                case 'contains':
                    if ($expected === '' || !str_contains($actualString, $expected)) {
                        return false;
                    }
                    break;

                case 'starts_with':
                    if ($expected === '' || !str_starts_with($actualString, $expected)) {
                        return false;
                    }
                    break;

                case 'ends_with':
                    if ($expected === '' || !str_ends_with($actualString, $expected)) {
                        return false;
                    }
                    break;

                case 'in':
                    if (!in_array($actualString, $this->splitExpectedList($expected), true)) {
                        return false;
                    }
                    break;

                case 'not_in':
                    if (in_array($actualString, $this->splitExpectedList($expected), true)) {
                        return false;
                    }
                    break;

                case 'regex':
                    if ($expected === '' || @preg_match('/' . str_replace('/', '\/', $expected) . '/i', (string) ($actual ?? '')) !== 1) {
                        return false;
                    }
                    break;

                case 'exists':
                case 'not_empty':
                    if (!$this->isFilledValue($actual)) {
                        return false;
                    }
                    break;

                case 'not_exists':
                case 'empty':
                    if ($this->isFilledValue($actual)) {
                        return false;
                    }
                    break;
            }
        }

        return true;
    }

    private function splitExpectedList(string $expected): array
    {
        if ($expected === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($item) => strtolower(trim($item)),
            explode(',', $expected)
        )));
    }

    private function isFilledValue(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (is_array($value)) {
            return $value !== [];
        }

        return true;
    }
}
