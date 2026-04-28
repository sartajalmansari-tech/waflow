<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\WhatsAppChannel;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WhatsAppService
{
    public function sendText(
        string $to,
        string $text,
        ?Tenant $tenant = null,
        ?WhatsAppChannel $channel = null
    ): array
    {
        $credentials = $this->credentials($tenant, $channel);

        if (!$credentials) {
            return [
                'ok' => false,
                'status' => null,
                'provider_message_id' => null,
                'error' => 'WhatsApp token or phone number ID is missing for this tenant.',
                'body' => null,
            ];
        }

        $to = $this->normalizePhone($to);

        try {
            $response = Http::withToken($credentials['token'])
                ->timeout(20)
                ->post($this->sendUrl($credentials['phone_id']), [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'text',
                    'text' => ['body' => $text],
                ]);

            $body = $response->json();
            $error = $this->resolveApiError($body);
            $providerMessageId = data_get($body, 'messages.0.id');

            \Log::info('WA sendText response', [
                'tenant_id' => $tenant?->id,
                'channel_id' => $channel?->id,
                'to' => $to,
                'status' => $response->status(),
                'ok' => $response->successful(),
                'provider_message_id' => $providerMessageId,
                'error' => $error,
            ]);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'provider_message_id' => $providerMessageId,
                'error' => $response->successful() ? null : $error,
                'body' => $body,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'status' => null,
                'provider_message_id' => null,
                'error' => $exception->getMessage(),
                'body' => null,
            ];
        }
    }

    public function sendTemplate(
        string $to,
        string $template,
        array $params = [],
        ?Tenant $tenant = null,
        ?WhatsAppChannel $channel = null,
        array $options = []
    ): array
    {
        $credentials = $this->credentials($tenant, $channel);

        if (!$credentials) {
            return [
                'ok' => false,
                'status' => null,
                'provider_message_id' => null,
                'error' => 'WhatsApp token or phone number ID is missing for this tenant.',
                'body' => null,
            ];
        }

        $to = $this->normalizePhone($to);
        $templatePayload = $this->buildTemplatePayload($template, $params, $options);

        try {
            $response = Http::withToken($credentials['token'])
                ->timeout(20)
                ->post($this->sendUrl($credentials['phone_id']), [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'template',
                    'template' => $templatePayload,
                ]);

            $body = $response->json();
            $error = $this->resolveApiError($body);
            $providerMessageId = data_get($body, 'messages.0.id');

            \Log::info('WA sendTemplate response', [
                'tenant_id' => $tenant?->id,
                'channel_id' => $channel?->id,
                'to' => $to,
                'template' => $template,
                'language' => data_get($templatePayload, 'language.code'),
                'status' => $response->status(),
                'ok' => $response->successful(),
                'provider_message_id' => $providerMessageId,
                'error' => $error,
            ]);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'provider_message_id' => $providerMessageId,
                'error' => $response->successful() ? null : $error,
                'body' => $body,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'status' => null,
                'provider_message_id' => null,
                'error' => $exception->getMessage(),
                'body' => null,
            ];
        }
    }

    public function verifyCredentials(?Tenant $tenant = null, ?WhatsAppChannel $channel = null): array
    {
        $credentials = $this->credentials($tenant, $channel);

        if (!$credentials) {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'WhatsApp token or phone number ID is missing for this tenant.',
                'phone_id' => null,
                'display_phone_number' => null,
                'verified_name' => null,
            ];
        }

        try {
            $response = Http::withToken($credentials['token'])
                ->timeout(20)
                ->get(
                    'https://graph.facebook.com/v25.0/' . $credentials['phone_id'],
                    ['fields' => 'id,display_phone_number,verified_name,quality_rating']
                );

            $body = $response->json();
            $error = $this->resolveApiError($body);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'message' => $response->successful()
                    ? 'WhatsApp credentials verified.'
                    : $error,
                'phone_id' => data_get($body, 'id'),
                'display_phone_number' => data_get($body, 'display_phone_number'),
                'verified_name' => data_get($body, 'verified_name'),
                'quality_rating' => data_get($body, 'quality_rating'),
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'status' => null,
                'message' => $exception->getMessage(),
                'phone_id' => null,
                'display_phone_number' => null,
                'verified_name' => null,
            ];
        }
    }

    public function fetchTemplates(
        ?Tenant $tenant = null,
        int $perPage = 50,
        ?WhatsAppChannel $channel = null
    ): array
    {
        $credentials = $this->templateCredentials($tenant, $channel);
        if (!$credentials) {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'WhatsApp token or business account ID is missing for this tenant.',
                'templates' => [],
            ];
        }

        $templates = [];
        $nextUrl = null;
        $pages = 0;

        try {
            do {
                $request = Http::withToken($credentials['token'])->timeout(30);
                $response = $nextUrl
                    ? $request->get($nextUrl)
                    : $request->get($this->templateUrl($credentials['waba_id']), [
                        'fields' => 'id,name,status,language,category,components,rejected_reason',
                        'limit' => max(10, min($perPage, 200)),
                    ]);

                $body = $response->json();
                if (!$response->successful()) {
                    return [
                        'ok' => false,
                        'status' => $response->status(),
                        'message' => $this->resolveApiError($body),
                        'templates' => [],
                    ];
                }

                $templates = array_merge($templates, (array) data_get($body, 'data', []));
                $nextUrl = data_get($body, 'paging.next');
                $pages++;
            } while ($nextUrl && $pages < 10);

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Templates fetched successfully.',
                'templates' => $templates,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'status' => null,
                'message' => $exception->getMessage(),
                'templates' => [],
            ];
        }
    }

    public function submitTemplateForApproval(
        WhatsAppTemplate $template,
        ?Tenant $tenant = null,
        ?WhatsAppChannel $channel = null
    ): array
    {
        $credentials = $this->templateCredentials($tenant ?: $template->tenant, $channel);
        if (!$credentials) {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'WhatsApp token or business account ID is missing for this tenant.',
                'meta_template_id' => null,
                'template_status' => null,
                'body' => null,
            ];
        }

        $templateName = Str::of($template->name)
            ->lower()
            ->replaceMatches('/[^a-z0-9_]/', '_')
            ->replaceMatches('/_{2,}/', '_')
            ->trim('_')
            ->limit(512, '');

        if ($templateName->isEmpty()) {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'Template name contains no valid characters for Meta.',
                'meta_template_id' => null,
                'template_status' => null,
                'body' => null,
            ];
        }

        $bodyText = trim((string) data_get($template->components, 'body', ''));
        if ($bodyText === '') {
            return [
                'ok' => false,
                'status' => null,
                'message' => 'Template body is required to submit for approval.',
                'meta_template_id' => null,
                'template_status' => null,
                'body' => null,
            ];
        }

        $payload = [
            'name' => (string) $templateName,
            'category' => strtoupper(trim((string) ($template->category ?: 'utility'))),
            'language' => trim((string) ($template->language ?: 'en')),
            'components' => [
                [
                    'type' => 'BODY',
                    'text' => $bodyText,
                ],
            ],
            'allow_category_change' => true,
        ];

        try {
            $response = Http::withToken($credentials['token'])
                ->timeout(30)
                ->post($this->templateUrl($credentials['waba_id']), $payload);

            $body = $response->json();
            $errorMessage = $this->resolveApiError($body);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'message' => $response->successful() ? 'Template submitted to Meta for approval.' : $errorMessage,
                'meta_template_id' => data_get($body, 'id'),
                'template_status' => $this->normalizeTemplateStatus((string) data_get($body, 'status', 'pending')),
                'body' => $body,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'status' => null,
                'message' => $exception->getMessage(),
                'meta_template_id' => null,
                'template_status' => null,
                'body' => null,
            ];
        }
    }

    public function normalizeTemplateStatus(?string $status): string
    {
        $normalized = strtolower(trim((string) $status));

        return match ($normalized) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            'paused' => 'paused',
            'disabled' => 'disabled',
            'in_appeal' => 'in_appeal',
            'pending', 'pending_review', 'in_review' => 'pending',
            default => $normalized !== '' ? $normalized : 'draft',
        };
    }

    private function credentials(?Tenant $tenant, ?WhatsAppChannel $channel = null): ?array
    {
        $resolvedChannel = $this->resolveChannel($tenant, $channel);
        $token = $resolvedChannel?->whatsapp_access_token ?: $tenant?->whatsapp_access_token ?: env('WA_TOKEN');
        $phoneId = $resolvedChannel?->whatsapp_phone_id ?: $tenant?->whatsapp_phone_id ?: env('WA_PHONE_ID');

        if (!$token || !$phoneId) {
            \Log::warning('WhatsApp credentials missing', [
                'tenant_id' => $tenant?->id,
                'channel_id' => $resolvedChannel?->id,
            ]);

            return null;
        }

        return [
            'token' => $token,
            'phone_id' => $phoneId,
        ];
    }

    private function templateCredentials(?Tenant $tenant, ?WhatsAppChannel $channel = null): ?array
    {
        $resolvedChannel = $this->resolveChannel($tenant, $channel);
        $token = $resolvedChannel?->whatsapp_access_token ?: $tenant?->whatsapp_access_token ?: env('WA_TOKEN');
        $wabaId = $resolvedChannel?->whatsapp_business_account_id ?: $tenant?->whatsapp_business_account_id ?: env('WA_BUSINESS_ACCOUNT_ID');

        if (!$token || !$wabaId) {
            \Log::warning('WhatsApp template credentials missing', [
                'tenant_id' => $tenant?->id,
                'channel_id' => $resolvedChannel?->id,
            ]);

            return null;
        }

        return [
            'token' => $token,
            'waba_id' => $wabaId,
        ];
    }

    private function resolveChannel(?Tenant $tenant, ?WhatsAppChannel $channel = null): ?WhatsAppChannel
    {
        if (!$tenant) {
            return null;
        }

        if ($channel && (int) $channel->tenant_id === (int) $tenant->id) {
            return $channel;
        }

        return $tenant->whatsAppChannels()
            ->where('is_default', true)
            ->first();
    }

    private function sendUrl(string $phoneId): string
    {
        return 'https://graph.facebook.com/v25.0/' . trim($phoneId) . '/messages';
    }

    private function templateUrl(string $wabaId): string
    {
        return 'https://graph.facebook.com/v25.0/' . trim($wabaId) . '/message_templates';
    }

    private function normalizePhone(string $to): string
    {
        $normalized = preg_replace('/[^0-9]/', '', $to);

        return $normalized ?: trim($to);
    }

    private function resolveApiError(mixed $body): string
    {
        $code = (int) data_get($body, 'error.code', 0);
        $subCode = (int) data_get($body, 'error.error_subcode', 0);
        $message = trim((string) data_get($body, 'error.error_data.details', ''));

        if ($message === '') {
            $message = trim((string) data_get($body, 'error.message', ''));
        }

        if ($code === 100 && $subCode === 33) {
            return 'Invalid Phone Number ID. Check tenant WhatsApp Phone Number ID in Settings.';
        }

        if ($code === 190) {
            return 'WhatsApp access token is invalid or expired. Update token in tenant Settings.';
        }

        if ($code === 131047) {
            return 'Customer care window closed (24h). Send an approved template message.';
        }

        if ($code === 131026) {
            return 'Recipient phone number is not reachable on WhatsApp.';
        }

        return $message !== '' ? $message : 'WhatsApp API request failed.';
    }

    private function buildTemplatePayload(string $template, array $params, array $options): array
    {
        $languageCode = trim((string) ($options['language'] ?? 'en')) ?: 'en';
        $components = $options['components'] ?? null;

        if (is_array($components)) {
            $payload = [
                'name' => $template,
                'language' => ['code' => $languageCode],
            ];

            if ($components !== []) {
                $payload['components'] = $components;
            }

            return $payload;
        }

        $bodyParameters = collect($params)->map(fn ($param) => [
            'type' => 'text',
            'text' => (string) $param,
        ])->values()->all();

        $payload = [
            'name' => $template,
            'language' => ['code' => $languageCode],
        ];

        if ($bodyParameters !== []) {
            $payload['components'] = [
                [
                    'type' => 'body',
                    'parameters' => $bodyParameters,
                ],
            ];
        }

        return $payload;
    }
}
