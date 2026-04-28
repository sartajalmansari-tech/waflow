<?php

namespace App\Services;

use App\Models\Flow;
use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\FlowTrigger;
use App\Models\Tenant;
use App\Models\WhatsAppChannel;

class TriggerService
{
    public function handle($event): int
    {
        $payload = is_array($event->payload) ? $event->payload : [];
        $forcedFlowId = (int) ($payload['flow_id'] ?? 0);

        if ($forcedFlowId > 0) {
            return $this->runExecution($event->tenant_id, $forcedFlowId, $payload, null) ? 1 : 0;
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
            if (!$this->matchesChannel($trigger, $payload)) {
                continue;
            }

            if (!$this->checkConditions($trigger->conditions, $payload)) {
                continue;
            }

            $execution = $this->runExecution($tenantId, $trigger->flow_id, $payload, $trigger);
            if ($execution) {
                $executions[] = $execution;
            }

            if (!$runAll) {
                break;
            }
        }

        return $executions;
    }

    private function runExecution(int $tenantId, int $flowId, array $payload, ?FlowTrigger $trigger = null): ?FlowExecution
    {
        $startNode = FlowNode::where('flow_id', $flowId)
                ->where('type', 'start')
                ->first();

        if (!$startNode) {
            return null;
        }

        $flow = Flow::where('tenant_id', $tenantId)->find($flowId);
        $channelId = $this->resolveChannelId($tenantId, $payload, $trigger, $flow);
        if ($channelId) {
            $payload['channel_id'] = $channelId;
        }

        $execution = FlowExecution::create([
            'tenant_id' => $tenantId,
            'flow_id' => $flowId,
            'whatsapp_channel_id' => $channelId,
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

    private function matchesChannel(FlowTrigger $trigger, array $payload): bool
    {
        if (!$trigger->whatsapp_channel_id) {
            return true;
        }

        $incomingChannelId = (int) data_get($payload, 'channel_id', 0);
        if ($incomingChannelId > 0) {
            return $incomingChannelId === (int) $trigger->whatsapp_channel_id;
        }

        $incomingPhoneId = trim((string) data_get($payload, 'channel_phone_id', ''));
        if ($incomingPhoneId === '') {
            $activeCount = WhatsAppChannel::where('tenant_id', $trigger->tenant_id)
                ->where('is_active', true)
                ->count();
            if ($activeCount <= 1) {
                return true;
            }

            return false;
        }

        $channel = WhatsAppChannel::find($trigger->whatsapp_channel_id);
        if (!$channel) {
            return false;
        }

        return trim((string) $channel->whatsapp_phone_id) === $incomingPhoneId;
    }

    private function resolveChannelId(
        int $tenantId,
        array $payload,
        ?FlowTrigger $trigger,
        ?Flow $flow
    ): ?int {
        $fromPayload = (int) data_get($payload, 'channel_id', 0);
        if ($fromPayload > 0 && $this->isChannelOwnedByTenant($tenantId, $fromPayload)) {
            return $fromPayload;
        }

        $channelKey = trim((string) data_get($payload, 'channel_key', ''));
        if ($channelKey !== '') {
            $byKey = WhatsAppChannel::where('tenant_id', $tenantId)
                ->where('channel_key', $channelKey)
                ->value('id');
            if ($byKey) {
                return (int) $byKey;
            }
        }

        $phoneId = trim((string) data_get($payload, 'channel_phone_id', ''));
        if ($phoneId !== '') {
            $byPhone = WhatsAppChannel::where('tenant_id', $tenantId)
                ->where('whatsapp_phone_id', $phoneId)
                ->value('id');
            if ($byPhone) {
                return (int) $byPhone;
            }
        }

        if ($trigger?->whatsapp_channel_id && $this->isChannelOwnedByTenant($tenantId, (int) $trigger->whatsapp_channel_id)) {
            return (int) $trigger->whatsapp_channel_id;
        }

        if ($flow?->default_whatsapp_channel_id && $this->isChannelOwnedByTenant($tenantId, (int) $flow->default_whatsapp_channel_id)) {
            return (int) $flow->default_whatsapp_channel_id;
        }

        $default = WhatsAppChannel::where('tenant_id', $tenantId)
            ->where('is_default', true)
            ->value('id');

        if ($default) {
            return (int) $default;
        }

        $legacyTenant = Tenant::find($tenantId);
        if (!$legacyTenant || !filled($legacyTenant->whatsapp_phone_id)) {
            return null;
        }

        $legacyChannel = WhatsAppChannel::where('tenant_id', $tenantId)
            ->where('whatsapp_phone_id', $legacyTenant->whatsapp_phone_id)
            ->value('id');

        return $legacyChannel ? (int) $legacyChannel : null;
    }

    private function isChannelOwnedByTenant(int $tenantId, int $channelId): bool
    {
        return WhatsAppChannel::where('tenant_id', $tenantId)
            ->where('id', $channelId)
            ->exists();
    }
}
