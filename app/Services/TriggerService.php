<?php

namespace App\Services;

use App\Models\FlowTrigger;
use App\Models\FlowExecution;

class TriggerService
{
    public function handle($event)
    {
        $triggers = FlowTrigger::where('event_name', $event->event_name)->get();

        foreach ($triggers as $trigger) {

            if ($this->checkConditions($trigger->conditions, $event->payload)) {

                FlowExecution::create([
                    'tenant_id' => $event->tenant_id,
                    'flow_id' => $trigger->flow_id,
                    'contact_phone' => $event->payload['phone'],
                    'current_node_id' => 1,
                    'context' => $event->payload
                ]);
            }
        }
    }

    private function checkConditions($conditions, $payload)
    {
        if (!$conditions) return true;

        foreach ($conditions as $condition) {

            $field = $condition['field'];
            $operator = $condition['operator'];
            $value = $condition['value'];

            $actual = $payload[$field] ?? null;

            switch ($operator) {
                case '=':
                    if ($actual != $value) return false;
                    break;

                case '>':
                    if ($actual <= $value) return false;
                    break;

                case '<':
                    if ($actual >= $value) return false;
                    break;

                case 'contains':
                    if (!str_contains($actual, $value)) return false;
                    break;
            }
        }

        return true;
    }
}