<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WhatsAppService
{
    public function sendText($to, $text)
    {
        return Http::withToken(env('WA_TOKEN'))->post(
            "https://graph.facebook.com/v25.0/".env('WA_PHONE_ID')."/messages",
            [
                "messaging_product" => "whatsapp",
                "to" => $to,
                "type" => "text",
                "text" => ["body" => $text]
            ]
        );
        \Log::info('WA RESPONSE:', $response->json());
    }

    public function sendTemplate($to, $template, $params = [])
    {
        return Http::withToken(env('WA_TOKEN'))->post(
            "https://graph.facebook.com/v25.0/".env('WA_PHONE_ID')."/messages",
            [
                "messaging_product" => "whatsapp",
                "to" => $to,
                "type" => "template",
                "template" => [
                    "name" => $template,
                    "language" => ["code" => "en"],
                    "components" => [
                        [
                            "type" => "body",
                            "parameters" => collect($params)->map(fn($p)=>[
                                "type"=>"text",
                                "text"=>$p
                            ])->toArray()
                        ]
                    ]
                ]
            ]
        );
        \Log::info('WA RESPONSE:', $response->json());
    }
}