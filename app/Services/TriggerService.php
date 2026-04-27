<?php

namespace App\Services;

use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\FlowTrigger;

class TriggerService
{
    public function handle($event): void
    {
        $triggers = FlowTrigger::where('tenant_id', $event->tenant_id)
            ->where('event_name', $event->event_name)
            ->get();

        foreach ($triggers as $trigger) {
            if (!$this->checkConditions($trigger->conditions, $event->payload ?? [])) {
                continue;
            }

            $startNode = FlowNode::where('flow_id', $trigger->flow_id)
                ->where('type', 'start')
                ->first();

            if (!$startNode) {
                continue;
            }

            FlowExecution::create([
                'tenant_id' => $event->tenant_id,
                'flow_id' => $trigger->flow_id,
                'contact_phone' => data_get($event->payload, 'phone', ''),
                'current_node_id' => $startNode->id,
                'context' => $event->payload ?? [],
                'status' => 'running',
            ]);
        }
    }

    private function checkConditions($conditions, array $payload): bool
    {
        if (!$conditions || !is_array($conditions)) {
            return true;
        }

        foreach ($conditions as $condition) {
            $field = $condition['field'] ?? null;
            $operator = $condition['operator'] ?? '=';
            $value = $condition['value'] ?? null;

            if (!$field) {
                continue;
            }

            $actual = data_get($payload, $field);

            switch ($operator) {
                case '=':
                case '==':
                    if ($actual != $value) {
                        return false;
                    }
                    break;

                case '!=':
                case '<>':
                    if ($actual == $value) {
                        return false;
                    }
                    break;

                case '>':
                    if (!is_numeric($actual) || !is_numeric($value) || $actual <= $value) {
                        return false;
                    }
                    break;

                case '<':
                    if (!is_numeric($actual) || !is_numeric($value) || $actual >= $value) {
                        return false;
                    }
                    break;

                case 'contains':
                    if (!str_contains(strtolower((string) $actual), strtolower((string) $value))) {
                        return false;
                    }
                    break;
            }
        }

        return true;
    }
}
