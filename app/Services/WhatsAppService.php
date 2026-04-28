<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Http;

class WhatsAppService
{
    public function sendText(string $to, string $text, ?Tenant $tenant = null): array
    {
        $credentials = $this->credentials($tenant);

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
        array $options = []
    ): array
    {
        $credentials = $this->credentials($tenant);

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

    public function verifyCredentials(?Tenant $tenant = null): array
    {
        $credentials = $this->credentials($tenant);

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

    private function credentials(?Tenant $tenant): ?array
    {
        $token = $tenant?->whatsapp_access_token ?: env('WA_TOKEN');
        $phoneId = $tenant?->whatsapp_phone_id ?: env('WA_PHONE_ID');

        if (!$token || !$phoneId) {
            \Log::warning('WhatsApp credentials missing', [
                'tenant_id' => $tenant?->id,
            ]);

            return null;
        }

        return [
            'token' => $token,
            'phone_id' => $phoneId,
        ];
    }

    private function sendUrl(string $phoneId): string
    {
        return 'https://graph.facebook.com/v25.0/' . trim($phoneId) . '/messages';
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
