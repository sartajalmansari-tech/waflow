<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WhatsAppService
{
    public function sendText($to, $text)
    {
        $response = Http::withToken(env('WA_TOKEN'))->post(
            'https://graph.facebook.com/v25.0/' . env('WA_PHONE_ID') . '/messages',
            [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'text',
                'text' => ['body' => $text],
            ]
        );

        \Log::info('WA sendText response', [
            'status' => $response->status(),
            'body' => $response->json(),
        ]);

        return $response;
    }

    public function sendTemplate($to, $template, $params = [])
    {
        $response = Http::withToken(env('WA_TOKEN'))->post(
            'https://graph.facebook.com/v25.0/' . env('WA_PHONE_ID') . '/messages',
            [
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
            ]
        );

        \Log::info('WA sendTemplate response', [
            'status' => $response->status(),
            'body' => $response->json(),
        ]);

        return $response;
    }
}
