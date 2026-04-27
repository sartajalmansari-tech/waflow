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

        try {
            $response = Http::withToken($credentials['token'])
                ->timeout(20)
                ->post('https://graph.facebook.com/v25.0/' . $credentials['phone_id'] . '/messages', [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'text',
                    'text' => ['body' => $text],
                ]);

            $body = $response->json();
            $error = data_get($body, 'error.message');
            $providerMessageId = data_get($body, 'messages.0.id');

            \Log::info('WA sendText response', [
                'tenant_id' => $tenant?->id,
                'status' => $response->status(),
                'ok' => $response->successful(),
                'provider_message_id' => $providerMessageId,
                'error' => $error,
            ]);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'provider_message_id' => $providerMessageId,
                'error' => $response->successful() ? null : ($error ?: 'WhatsApp API request failed.'),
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

    public function sendTemplate(string $to, string $template, array $params = [], ?Tenant $tenant = null): array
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

        try {
            $response = Http::withToken($credentials['token'])
                ->timeout(20)
                ->post('https://graph.facebook.com/v25.0/' . $credentials['phone_id'] . '/messages', [
                    'messaging_product' => 'whatsapp',
                    'to' => $to,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => 'en'],
                        'components' => [
                            [
                                'type' => 'body',
                                'parameters' => collect($params)->map(fn ($param) => [
                                    'type' => 'text',
                                    'text' => $param,
                                ])->toArray(),
                            ],
                        ],
                    ],
                ]);

            $body = $response->json();
            $error = data_get($body, 'error.message');
            $providerMessageId = data_get($body, 'messages.0.id');

            \Log::info('WA sendTemplate response', [
                'tenant_id' => $tenant?->id,
                'status' => $response->status(),
                'ok' => $response->successful(),
                'provider_message_id' => $providerMessageId,
                'error' => $error,
            ]);

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'provider_message_id' => $providerMessageId,
                'error' => $response->successful() ? null : ($error ?: 'WhatsApp API request failed.'),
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
}
