<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\FlowEdge;
use App\Models\FlowExecution;
use App\Models\FlowNode;
use App\Models\MessageLog;
use App\Models\ServiceBooking;
use App\Models\ServiceTicket;
use App\Models\WhatsAppChannel;
use Illuminate\Support\Carbon;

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
        $inputPayload = $this->normalizeInput($input);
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
                    $nextNode = $this->handleMessageNode($execution, $node, $context);
                    break;

                case 'template':
                    $nextNode = $this->handleTemplateNode($execution, $node, $context);
                    break;

                case 'api_request':
                    $nextNode = $this->handleApiNode($execution, $node, $context);
                    break;

                case 'action':
                    $nextNode = $this->handleActionNode($execution, $node, $context);
                    break;

                case 'input':
                    [$nextNode, $inputConsumed] = $this->handleInputNode(
                        $execution,
                        $node,
                        $context,
                        $inputPayload,
                        $inputConsumed
                    );

                    if ($nextNode === null) {
                        return;
                    }

                    break;

                case 'form':
                    [$nextNode, $inputConsumed] = $this->handleFormNode(
                        $execution,
                        $node,
                        $context,
                        $inputPayload,
                        $inputConsumed
                    );

                    if ($nextNode === null) {
                        return;
                    }

                    break;

                case 'condition':
                    $nextNode = $this->resolveConditionNode($execution, $node, $context);
                    if ($nextNode === null) {
                        return;
                    }
                    break;

                default:
                    \Log::warning('Unknown node type', [
                        'execution_id' => $execution->id,
                        'node_id' => $node->id,
                        'type' => $node->type,
                    ]);

                    $this->parkExecution($execution, $node->id, $context);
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

    private function handleMessageNode(FlowExecution $execution, FlowNode $node, array &$context): ?int
    {
        $text = (string) data_get($node->config, 'text', '');
        $channel = $this->resolveExecutionChannel($execution, $context);

        if ($text !== '') {
            $rendered = $this->parseVariables($text, $context);
            $result = app(WhatsAppService::class)->sendText(
                $execution->contact_phone,
                $rendered,
                $execution->tenant,
                $channel
            );

            $context['last_outbound'] = [
                'type' => 'message',
                'node_id' => $node->id,
                'ok' => (bool) ($result['ok'] ?? false),
                'status' => $result['status'] ?? null,
                'provider_message_id' => $result['provider_message_id'] ?? null,
                'error' => $result['error'] ?? null,
            ];

            if (!($result['ok'] ?? false)) {
                \Log::warning('Flow WhatsApp message failed', [
                    'execution_id' => $execution->id,
                    'tenant_id' => $execution->tenant_id,
                    'node_id' => $node->id,
                    'error' => $result['error'] ?? null,
                ]);
            }

            $this->storeOutboundConversationMessage(
                $execution,
                $node,
                $rendered,
                'text',
                [
                    'source' => 'flow',
                    'node_type' => 'message',
                ],
                $result
            );
        }

        return $node->next_node_id;
    }

    private function handleTemplateNode(FlowExecution $execution, FlowNode $node, array &$context): ?int
    {
        $templateName = (string) data_get($node->config, 'template_name', '');
        $channel = $this->resolveExecutionChannel($execution, $context);
        if ($templateName === '') {
            $context['last_outbound'] = [
                'type' => 'template',
                'node_id' => $node->id,
                'ok' => false,
                'error' => 'Template name is missing.',
            ];

            return $node->next_node_id;
        }

        $paramsConfig = data_get($node->config, 'params', []);
        $params = $this->buildTemplateParams($paramsConfig, $context);
        $templateOptions = [
            'language' => (string) data_get($node->config, 'language_code', 'en'),
        ];

        $components = $this->normalizeTemplateComponents(data_get($node->config, 'components'));
        if (is_array($components)) {
            $templateOptions['components'] = $this->renderMixed($components, $context);
        }

        $result = app(WhatsAppService::class)->sendTemplate(
            $execution->contact_phone,
            $templateName,
            $params,
            $execution->tenant,
            $channel,
            $templateOptions
        );

        $context['last_outbound'] = [
            'type' => 'template',
            'node_id' => $node->id,
            'template_name' => $templateName,
            'language_code' => $templateOptions['language'] ?: 'en',
            'ok' => (bool) ($result['ok'] ?? false),
            'status' => $result['status'] ?? null,
            'provider_message_id' => $result['provider_message_id'] ?? null,
            'error' => $result['error'] ?? null,
        ];
        $context['last_template'] = [
            'name' => $templateName,
            'node_id' => $node->id,
            'language_code' => $templateOptions['language'] ?: 'en',
        ];

        $preview = (string) data_get($node->config, 'preview_text', '');
        if ($preview === '') {
            $preview = 'Template: ' . $templateName;
        }
        $preview = $this->parseVariables($preview, $context);

        $this->storeOutboundConversationMessage(
            $execution,
            $node,
            $preview,
            'template',
            [
                'source' => 'flow',
                'node_type' => 'template',
                'template_name' => $templateName,
                'template_language' => $templateOptions['language'] ?: 'en',
                'template_params' => $params,
            ],
            $result
        );

        return $node->next_node_id;
    }

    private function handleApiNode(FlowExecution $execution, FlowNode $node, array &$context): ?int
    {
        $config = is_array($node->config) ? $node->config : [];
        $result = app(ApiNodeService::class)->call($config, $context);
        $storeAs = (string) ($config['store_as'] ?? 'api_response');

        data_set($context, $storeAs, $result['body'] ?? null);
        $context['last_api_request'] = [
            'node_id' => $node->id,
            'ok' => (bool) ($result['ok'] ?? false),
            'status' => $result['status'] ?? null,
            'error' => $result['error'] ?? null,
        ];

        if (!($result['ok'] ?? false)) {
            \Log::warning('Flow API node failed', [
                'execution_id' => $execution->id,
                'node_id' => $node->id,
                'error' => $result['error'] ?? null,
            ]);
        }

        return $node->next_node_id;
    }

    private function handleActionNode(FlowExecution $execution, FlowNode $node, array &$context): ?int
    {
        $config = is_array($node->config) ? $node->config : [];
        $action = (string) ($config['action'] ?? '');

        if ($action === '') {
            $context['last_action'] = [
                'node_id' => $node->id,
                'ok' => false,
                'error' => 'Action name is missing.',
            ];

            return $node->next_node_id;
        }

        try {
            $result = $this->executeAction($execution, $action, $config, $context);
            $context['last_action'] = [
                'node_id' => $node->id,
                'action' => $action,
                'ok' => true,
                'result' => $result,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            $context['last_action'] = [
                'node_id' => $node->id,
                'action' => $action,
                'ok' => false,
                'error' => $exception->getMessage(),
            ];
        }

        return $node->next_node_id;
    }

    private function handleInputNode(
        FlowExecution $execution,
        FlowNode $node,
        array &$context,
        ?array $inputPayload,
        bool $inputConsumed
    ): array {
        if ($inputConsumed || !$inputPayload) {
            $this->parkExecution($execution, $node->id, $context);
            return [null, $inputConsumed];
        }

        $key = (string) data_get($node->config, 'key', 'reply');
        $valueSource = strtolower(trim((string) data_get($node->config, 'value_source', 'text')));
        $valuePath = trim((string) data_get($node->config, 'value_path', 'payload.button_payload'));
        $normalize = $this->toBool(data_get($node->config, 'normalize', true), true);

        $value = match ($valueSource) {
            'raw' => (string) ($inputPayload['raw'] ?? ''),
            'payload_id', 'button_payload' => (string) data_get($inputPayload, 'payload.button_payload', ''),
            'type' => (string) ($inputPayload['type'] ?? 'text'),
            'path' => $valuePath !== '' ? (string) data_get($inputPayload, $valuePath, '') : '',
            default => (string) ($inputPayload['text'] ?? ''),
        };

        if ($value === '' && in_array($valueSource, ['payload_id', 'button_payload', 'path'], true)) {
            $value = (string) ($inputPayload['text'] ?? '');
        }

        if ($normalize) {
            $value = strtolower(trim($value));
        }

        data_set($context, $key, $value);
        $context['reply'] = $value;
        $context['reply_text'] = (string) ($inputPayload['text'] ?? '');
        $context['reply_raw'] = (string) ($inputPayload['raw'] ?? '');
        $context['reply_payload'] = data_get($inputPayload, 'payload.button_payload');
        $context['reply_type'] = (string) ($inputPayload['type'] ?? 'text');
        $context['last_input'] = $inputPayload;

        return [$node->next_node_id, true];
    }

    private function handleFormNode(
        FlowExecution $execution,
        FlowNode $node,
        array &$context,
        ?array $inputPayload,
        bool $inputConsumed
    ): array {
        if ($inputConsumed || !$inputPayload) {
            $this->parkExecution($execution, $node->id, $context);
            return [null, $inputConsumed];
        }

        $targetKey = (string) data_get($node->config, 'key', 'form');
        $fields = data_get($node->config, 'fields', []);
        $rawInput = (string) ($inputPayload['raw'] ?? '');
        if ($rawInput === '') {
            $rawInput = (string) ($inputPayload['text_raw'] ?? $inputPayload['text'] ?? '');
        }

        $parsed = $this->parseFormResponse($rawInput, is_array($fields) ? $fields : []);

        if (!$parsed) {
            $parsed = ['raw' => $inputPayload['raw']];
        }

        data_set($context, $targetKey, $parsed);
        $context['last_form'] = [
            'key' => $targetKey,
            'values' => $parsed,
        ];

        return [$node->next_node_id, true];
    }

    private function resolveConditionNode(FlowExecution $execution, FlowNode $node, array $context): ?int
    {
        $edges = FlowEdge::where('from_node_id', $node->id)
            ->orderBy('id')
            ->get();

        foreach ($edges as $edge) {
            if ($this->matchesCondition($edge, $context)) {
                return $edge->to_node_id;
            }
        }

        \Log::warning('No condition matched', [
            'execution_id' => $execution->id,
            'node_id' => $node->id,
            'context' => $context,
        ]);

        $this->parkExecution($execution, $node->id, $context);

        return null;
    }

    private function executeAction(FlowExecution $execution, string $action, array $config, array &$context): array
    {
        if ($action === 'noop') {
            return ['ok' => true, 'message' => 'No operation'];
        }

        if ($action === 'set_context') {
            return $this->actionSetContext($config, $context);
        }

        if ($action === 'copy_context') {
            return $this->actionCopyContext($config, $context);
        }

        if ($action === 'clear_context') {
            return $this->actionClearContext($config, $context);
        }

        if ($action === 'parse_json') {
            return $this->actionParseJson($config, $context);
        }

        $tenant = $execution->tenant;
        $contact = Contact::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => $execution->contact_phone],
            ['name' => null, 'meta' => []]
        );

        if ($action === 'update_contact') {
            return $this->actionUpdateContact($contact, $config, $context);
        }

        $serviceDesk = app(ServiceDeskService::class);

        return match ($action) {
            'create_ticket' => $this->actionCreateTicket($serviceDesk, $tenant, $contact, $config, $context),
            'lookup_ticket' => $this->actionLookupTicket($serviceDesk, $tenant, $config, $context),
            'book_slot' => $this->actionBookSlot($serviceDesk, $tenant, $config, $context, false),
            'reschedule_slot' => $this->actionBookSlot($serviceDesk, $tenant, $config, $context, true),
            'available_slots' => $this->actionAvailableSlots($serviceDesk, $tenant, $config, $context),
            'issue_service_otp' => $this->actionIssueOtp($serviceDesk, $tenant, $config, $context),
            'complete_with_otp' => $this->actionCompleteOtp($serviceDesk, $tenant, $config, $context),
            default => throw new \RuntimeException('Unknown action node: ' . $action),
        };
    }

    private function actionCreateTicket(ServiceDeskService $serviceDesk, $tenant, Contact $contact, array $config, array &$context): array
    {
        $sourceKey = (string) ($config['source_key'] ?? 'form');
        $storeKey = (string) ($config['store_key'] ?? 'ticket');
        $payload = data_get($context, $sourceKey, []);
        if (!is_array($payload)) {
            $payload = ['raw' => $payload];
        }

        $ticket = $serviceDesk->createTicket($tenant, $contact, $payload);
        $ticketData = $this->serializeTicket($ticket);
        data_set($context, $storeKey, $ticketData);
        $context['ticket_number'] = $ticket->ticket_number;

        return $ticketData;
    }

    private function actionLookupTicket(ServiceDeskService $serviceDesk, $tenant, array $config, array &$context): array
    {
        $ticketKey = (string) ($config['ticket_number_key'] ?? 'ticket_number');
        $storeKey = (string) ($config['store_key'] ?? 'ticket');
        $ticketNumber = trim((string) data_get($context, $ticketKey, ''));
        $ticket = $ticketNumber !== '' ? $serviceDesk->lookupTicket($tenant, $ticketNumber) : null;

        $data = $ticket ? $this->serializeTicket($ticket) : null;
        data_set($context, $storeKey, $data);
        $context['ticket_found'] = $ticket ? 'yes' : 'no';

        return [
            'found' => (bool) $ticket,
            'ticket' => $data,
        ];
    }

    private function actionBookSlot(
        ServiceDeskService $serviceDesk,
        $tenant,
        array $config,
        array &$context,
        bool $isReschedule
    ): array {
        $ticketKey = (string) ($config['ticket_key'] ?? 'ticket');
        $slotKey = (string) ($config['slot_key'] ?? 'preferred_slot');
        $bookingType = (string) ($config['booking_type'] ?? 'free_video');
        $storeKey = (string) ($config['store_key'] ?? 'booking');

        $ticketId = (int) data_get($context, $ticketKey . '.id');
        if ($ticketId <= 0) {
            throw new \RuntimeException('Ticket is required for slot booking.');
        }

        $ticket = ServiceTicket::where('tenant_id', $tenant->id)->findOrFail($ticketId);
        $slotInput = trim((string) data_get($context, $slotKey, ''));
        if ($slotInput === '') {
            throw new \RuntimeException('Slot value is missing.');
        }

        $slotAt = Carbon::parse($slotInput);
        $booking = $serviceDesk->createOrRescheduleBooking($tenant, $ticket, $slotAt, $bookingType, $isReschedule);
        $bookingData = $this->serializeBooking($booking);
        data_set($context, $storeKey, $bookingData);

        return $bookingData;
    }

    private function actionAvailableSlots(ServiceDeskService $serviceDesk, $tenant, array $config, array &$context): array
    {
        $days = (int) ($config['days'] ?? 10);
        $storeKey = (string) ($config['store_key'] ?? 'available_slots');
        $from = Carbon::now();
        $slots = $serviceDesk->availableSlots($tenant, $from, max(1, $days));
        data_set($context, $storeKey, $slots);

        return [
            'count' => count($slots),
            'slots' => $slots,
        ];
    }

    private function actionIssueOtp(ServiceDeskService $serviceDesk, $tenant, array $config, array &$context): array
    {
        $bookingKey = (string) ($config['booking_key'] ?? 'booking');
        $storeKey = (string) ($config['store_key'] ?? 'booking');
        $bookingId = (int) data_get($context, $bookingKey . '.id');
        if ($bookingId <= 0) {
            throw new \RuntimeException('Booking is required to issue OTP.');
        }

        $booking = ServiceBooking::where('tenant_id', $tenant->id)->findOrFail($bookingId);
        $booking = $serviceDesk->issueServiceOtp($booking);
        $data = $this->serializeBooking($booking);
        data_set($context, $storeKey, $data);
        data_set($context, 'service_otp', $booking->service_otp);

        return $data;
    }

    private function actionCompleteOtp(ServiceDeskService $serviceDesk, $tenant, array $config, array &$context): array
    {
        $bookingKey = (string) ($config['booking_key'] ?? 'booking');
        $otpKey = (string) ($config['otp_key'] ?? 'service_otp');
        $confirmKey = (string) ($config['confirm_key'] ?? 'customer_confirmed');
        $storeKey = (string) ($config['store_key'] ?? 'booking');
        $bookingId = (int) data_get($context, $bookingKey . '.id');
        if ($bookingId <= 0) {
            throw new \RuntimeException('Booking is required for OTP completion.');
        }

        $booking = ServiceBooking::where('tenant_id', $tenant->id)->findOrFail($bookingId);
        $otp = trim((string) data_get($context, $otpKey, ''));
        $confirmedRaw = strtolower(trim((string) data_get($context, $confirmKey, 'yes')));
        $customerConfirmed = in_array($confirmedRaw, ['yes', 'y', 'true', '1', 'ha', 'haa'], true);
        $booking = $serviceDesk->completeByOtp($booking, $otp, $customerConfirmed);
        $data = $this->serializeBooking($booking);
        data_set($context, $storeKey, $data);
        data_set($context, 'ticket_status', $booking->ticket->status);

        return $data;
    }

    private function actionSetContext(array $config, array &$context): array
    {
        $values = $config['values'] ?? [];
        if (is_string($values)) {
            $decoded = json_decode($values, true);
            $values = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($values)) {
            throw new \RuntimeException('set_context action requires object-like "values".');
        }

        $written = [];
        foreach ($values as $key => $value) {
            if (!is_string($key) || trim($key) === '') {
                continue;
            }

            data_set($context, $key, $this->renderMixed($value, $context));
            $written[] = $key;
        }

        return [
            'written_keys' => $written,
            'count' => count($written),
        ];
    }

    private function actionCopyContext(array $config, array &$context): array
    {
        $from = trim((string) ($config['from_key'] ?? ''));
        $to = trim((string) ($config['to_key'] ?? ''));

        if ($from === '' || $to === '') {
            throw new \RuntimeException('copy_context action requires from_key and to_key.');
        }

        $value = data_get($context, $from);
        data_set($context, $to, $value);

        return [
            'from' => $from,
            'to' => $to,
        ];
    }

    private function actionClearContext(array $config, array &$context): array
    {
        $keys = $config['keys'] ?? [];
        if (is_string($keys)) {
            $keys = array_filter(array_map('trim', explode(',', $keys)));
        }

        if (!is_array($keys) || $keys === []) {
            throw new \RuntimeException('clear_context action requires keys array.');
        }

        foreach ($keys as $key) {
            if (!is_string($key) || trim($key) === '') {
                continue;
            }

            data_forget($context, $key);
        }

        return [
            'cleared' => array_values(array_filter($keys, fn ($item) => is_string($item) && trim($item) !== '')),
        ];
    }

    private function actionParseJson(array $config, array &$context): array
    {
        $sourceKey = trim((string) ($config['source_key'] ?? 'reply_raw'));
        $targetKey = trim((string) ($config['target_key'] ?? 'parsed_json'));
        $fallbackRaw = $this->toBool($config['fallback_raw'] ?? true, true);
        $value = data_get($context, $sourceKey);

        if (is_array($value)) {
            data_set($context, $targetKey, $value);

            return ['ok' => true, 'source' => $sourceKey, 'target' => $targetKey];
        }

        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            throw new \RuntimeException('parse_json source is empty.');
        }

        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            if ($fallbackRaw) {
                data_set($context, $targetKey, ['raw' => $raw]);

                return [
                    'ok' => false,
                    'source' => $sourceKey,
                    'target' => $targetKey,
                    'error' => 'Invalid JSON, raw stored.',
                ];
            }

            throw new \RuntimeException('parse_json failed: invalid JSON.');
        }

        data_set($context, $targetKey, $decoded);

        return ['ok' => true, 'source' => $sourceKey, 'target' => $targetKey];
    }

    private function actionUpdateContact(Contact $contact, array $config, array &$context): array
    {
        $nameKey = trim((string) ($config['name_key'] ?? 'name'));
        $phoneKey = trim((string) ($config['phone_key'] ?? ''));
        $metaKey = trim((string) ($config['meta_key'] ?? 'form'));
        $mergeMeta = $this->toBool($config['merge_meta'] ?? true, true);

        $name = $nameKey !== '' ? trim((string) data_get($context, $nameKey, '')) : '';
        $phone = $phoneKey !== '' ? trim((string) data_get($context, $phoneKey, '')) : '';
        $metaValue = $metaKey !== '' ? data_get($context, $metaKey, []) : [];
        $metaPayload = is_array($metaValue) ? $metaValue : ['value' => $metaValue];
        $existingMeta = is_array($contact->meta) ? $contact->meta : [];
        $meta = $mergeMeta ? array_replace_recursive($existingMeta, $metaPayload) : $metaPayload;

        $updates = ['meta' => $meta];
        if ($name !== '') {
            $updates['name'] = $name;
        }
        if ($phone !== '') {
            $updates['phone'] = $phone;
        }

        $contact->update($updates);

        data_set($context, 'contact', [
            'id' => $contact->id,
            'name' => $contact->name,
            'phone' => $contact->phone,
            'meta' => $contact->meta,
        ]);

        return [
            'contact_id' => $contact->id,
            'name' => $contact->name,
            'phone' => $contact->phone,
        ];
    }

    private function parkExecution(FlowExecution $execution, int $nodeId, array $context): void
    {
        $execution->update([
            'current_node_id' => $nodeId,
            'context' => $context,
            'status' => 'running',
        ]);
    }

    private function normalizeInput($input): ?array
    {
        if ($input === null) {
            return null;
        }

        if (is_array($input)) {
            $raw = (string) ($input['raw'] ?? $input['text'] ?? '');
            $textRaw = trim((string) ($input['text'] ?? $raw));
            $text = strtolower($textRaw);
            $payload = is_array($input['payload'] ?? null) ? $input['payload'] : [];
            $hasPayload = data_get($payload, 'button_payload') !== null || $payload !== [];

            if ($text === '' && !$hasPayload) {
                return null;
            }

            return [
                'raw' => $raw,
                'text' => $text,
                'text_raw' => $textRaw,
                'type' => (string) ($input['type'] ?? 'text'),
                'payload' => $payload,
            ];
        }

        $raw = (string) $input;
        $textRaw = trim($raw);
        $text = strtolower($textRaw);
        if ($text === '') {
            return null;
        }

        return [
            'raw' => $raw,
            'text' => $text,
            'text_raw' => $textRaw,
            'type' => 'text',
            'payload' => [],
        ];
    }

    private function parseFormResponse(string $raw, array $fields): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $result = [];
        foreach (preg_split('/\r\n|\r|\n/', $trimmed) as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode(':', $line, 2));
            if ($key === '') {
                continue;
            }

            $result[strtolower(str_replace(' ', '_', $key))] = $value;
        }

        if ($fields) {
            $allowed = [];
            foreach ($fields as $field) {
                $normalized = strtolower(str_replace(' ', '_', (string) $field));
                if (array_key_exists($normalized, $result)) {
                    $allowed[$normalized] = $result[$normalized];
                }
            }

            if ($allowed) {
                return $allowed;
            }
        }

        return $result;
    }

    private function matchesCondition(FlowEdge $edge, array $context): bool
    {
        $field = (string) ($edge->field ?: 'reply');
        $actualValue = data_get($context, $field);
        $actual = strtolower(trim((string) ($actualValue ?? '')));
        $expected = strtolower(trim((string) ($edge->value ?? '')));
        $operator = strtolower(trim((string) ($edge->operator ?? '=')));

        return match ($operator) {
            '=', '==' => $actual === $expected,
            '!=', '<>' => $actual !== $expected,
            'contains' => $expected !== '' && str_contains($actual, $expected),
            'starts_with' => $expected !== '' && str_starts_with($actual, $expected),
            'ends_with' => $expected !== '' && str_ends_with($actual, $expected),
            'in' => in_array($actual, $this->splitExpectedList($expected), true),
            'not_in' => !in_array($actual, $this->splitExpectedList($expected), true),
            'regex' => $expected !== '' && @preg_match('/' . str_replace('/', '\/', $expected) . '/i', (string) ($actualValue ?? '')) === 1,
            '>' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            '<' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            '>=' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            '<=' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'exists' => $this->isFilledValue($actualValue),
            'not_exists' => !$this->isFilledValue($actualValue),
            'empty' => !$this->isFilledValue($actualValue),
            'not_empty' => $this->isFilledValue($actualValue),
            default => false,
        };
    }

    private function parseVariables(string $text, array $context): string
    {
        return (string) preg_replace_callback('/\{\{([^}]+)\}\}/', function (array $matches) use ($context) {
            $resolved = data_get($context, trim($matches[1]));

            if ($resolved === null) {
                return '';
            }

            if (is_scalar($resolved)) {
                return (string) $resolved;
            }

            return json_encode($resolved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }, $text);
    }

    private function buildTemplateParams(mixed $paramsConfig, array $context): array
    {
        if (is_string($paramsConfig)) {
            $paramsConfig = array_filter(array_map('trim', explode('|', $paramsConfig)));
        }

        if (!is_array($paramsConfig)) {
            return [];
        }

        return array_values(array_map(function ($item) use ($context) {
            if (!is_string($item)) {
                return (string) $item;
            }

            return $this->parseVariables($item, $context);
        }, $paramsConfig));
    }

    private function normalizeTemplateComponents(mixed $components): ?array
    {
        if (is_array($components)) {
            return $components;
        }

        if (!is_string($components)) {
            return null;
        }

        $trimmed = trim($components);
        if ($trimmed === '') {
            return null;
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            return null;
        }

        return $decoded;
    }

    private function renderMixed(mixed $value, array $context): mixed
    {
        if (is_string($value)) {
            return $this->parseVariables($value, $context);
        }

        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                $result[$key] = $this->renderMixed($item, $context);
            }

            return $result;
        }

        return $value;
    }

    private function toBool(mixed $value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return $default;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        $normalized = strtolower(trim((string) $value));
        if ($normalized === '') {
            return $default;
        }

        return in_array($normalized, ['1', 'true', 'yes', 'y', 'on'], true);
    }

    private function storeOutboundConversationMessage(
        FlowExecution $execution,
        FlowNode $node,
        string $body,
        string $messageType,
        array $extraMeta,
        array $sendResult
    ): void {
        $phone = trim((string) $execution->contact_phone);
        if ($phone === '') {
            return;
        }

        $tenantId = (int) $execution->tenant_id;
        if ($tenantId <= 0) {
            return;
        }
        $channelId = $this->resolveExecutionChannelId($execution);

        $contact = Contact::firstOrCreate(
            [
                'tenant_id' => $tenantId,
                'phone' => $phone,
            ],
            [
                'name' => null,
                'meta' => [],
            ]
        );

        $conversation = Conversation::firstOrCreate(
            [
                'tenant_id' => $tenantId,
                'phone' => $phone,
                'channel' => 'whatsapp',
                'whatsapp_channel_id' => $channelId,
            ],
            [
                'contact_id' => $contact->id,
                'status' => 'open',
                'unread_count' => 0,
            ]
        );

        $deliveryStatus = ($sendResult['ok'] ?? false) ? 'sent' : 'failed';
        $message = ConversationMessage::create([
            'tenant_id' => $tenantId,
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'phone' => $phone,
            'direction' => 'outbound',
            'message_type' => $messageType,
            'whatsapp_channel_id' => $channelId,
            'provider_message_id' => $sendResult['provider_message_id'] ?? null,
            'delivery_status' => $deliveryStatus,
            'delivery_error' => ($sendResult['ok'] ?? false) ? null : ($sendResult['error'] ?? 'Failed to send WhatsApp message.'),
            'body' => $body,
            'meta' => array_merge([
                'source' => 'flow',
                'flow_id' => $execution->flow_id,
                'flow_execution_id' => $execution->id,
                'node_id' => $node->id,
                'wa_status' => $sendResult['status'] ?? null,
                'wa_response' => $sendResult['body'] ?? null,
                'channel_id' => $channelId,
            ], $extraMeta),
            'sent_at' => Carbon::now(),
        ]);

        $conversation->update([
            'contact_id' => $conversation->contact_id ?: $contact->id,
            'last_message_preview' => $message->body,
            'last_message_at' => $message->created_at,
        ]);

        MessageLog::create([
            'tenant_id' => $tenantId,
            'phone' => $phone,
            'message' => $body,
            'direction' => 'outbound',
        ]);
    }

    private function resolveExecutionChannelId(FlowExecution $execution): ?int
    {
        if ($execution->whatsapp_channel_id) {
            return (int) $execution->whatsapp_channel_id;
        }

        $context = is_array($execution->context) ? $execution->context : [];
        $fromContext = (int) data_get($context, 'channel_id', 0);
        if ($fromContext > 0) {
            return $fromContext;
        }

        return null;
    }

    private function resolveExecutionChannel(FlowExecution $execution, array &$context): ?WhatsAppChannel
    {
        $channelId = $this->resolveExecutionChannelId($execution);
        if (!$channelId) {
            return null;
        }

        $channel = WhatsAppChannel::where('tenant_id', $execution->tenant_id)->find($channelId);
        if (!$channel) {
            return null;
        }

        if (!(int) $execution->whatsapp_channel_id) {
            $execution->update(['whatsapp_channel_id' => $channel->id]);
        }

        if (!data_get($context, 'channel_id')) {
            $context['channel_id'] = $channel->id;
        }
        if (!data_get($context, 'channel_key')) {
            $context['channel_key'] = $channel->channel_key;
        }
        if (!data_get($context, 'channel_phone_id')) {
            $context['channel_phone_id'] = $channel->whatsapp_phone_id;
        }

        return $channel;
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

    private function serializeTicket(ServiceTicket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'status' => $ticket->status,
            'category' => $ticket->category,
            'sub_category' => $ticket->sub_category,
            'product_name' => $ticket->product_name,
            'city' => $ticket->city,
            'state' => $ticket->state,
            'pincode' => $ticket->pincode,
            'payment_status' => $ticket->payment_status,
            'charges_amount' => $ticket->charges_amount,
            'meta' => $ticket->meta,
        ];
    }

    private function serializeBooking(ServiceBooking $booking): array
    {
        return [
            'id' => $booking->id,
            'service_ticket_id' => $booking->service_ticket_id,
            'technician_id' => $booking->technician_id,
            'status' => $booking->status,
            'booking_type' => $booking->booking_type,
            'slot_at' => optional($booking->slot_at)->toDateTimeString(),
            'reschedule_count' => $booking->reschedule_count,
            'visit_id' => $booking->visit_id,
            'otp_sent_at' => optional($booking->otp_sent_at)->toDateTimeString(),
            'customer_confirmed_at' => optional($booking->customer_confirmed_at)->toDateTimeString(),
            'meta' => $booking->meta,
        ];
    }
}
