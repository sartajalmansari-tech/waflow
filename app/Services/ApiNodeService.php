<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class ApiNodeService
{
    public function call(array $config, array $context): array
    {
        $method = strtoupper((string) ($config['method'] ?? 'POST'));
        $url = $this->render((string) ($config['url'] ?? ''), $context);

        if ($url === '') {
            return [
                'ok' => false,
                'status' => null,
                'body' => null,
                'error' => 'API node URL is missing.',
            ];
        }

        $headers = [];
        foreach (($config['headers'] ?? []) as $key => $value) {
            $headers[(string) $key] = $this->render((string) $value, $context);
        }

        $timeout = (int) ($config['timeout'] ?? 20);
        $bodyTemplate = $config['body'] ?? [];
        $payload = $this->renderRecursive($bodyTemplate, $context);

        try {
            $request = Http::withHeaders($headers)->timeout($timeout);
            $response = match ($method) {
                'GET' => $request->get($url, is_array($payload) ? $payload : []),
                'PUT' => $request->put($url, $payload),
                'PATCH' => $request->patch($url, $payload),
                'DELETE' => $request->delete($url, is_array($payload) ? $payload : []),
                default => $request->post($url, $payload),
            };

            $body = $response->json();
            if (!is_array($body)) {
                $body = ['raw' => $response->body()];
            }

            return [
                'ok' => $response->successful(),
                'status' => $response->status(),
                'body' => $body,
                'error' => $response->successful() ? null : (data_get($body, 'message') ?: 'API request failed.'),
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'ok' => false,
                'status' => null,
                'body' => null,
                'error' => $exception->getMessage(),
            ];
        }
    }

    private function renderRecursive(mixed $template, array $context): mixed
    {
        if (is_string($template)) {
            return $this->render($template, $context);
        }

        if (is_array($template)) {
            $result = [];
            foreach ($template as $key => $value) {
                $result[$key] = $this->renderRecursive($value, $context);
            }

            return $result;
        }

        return $template;
    }

    private function render(string $value, array $context): string
    {
        return (string) preg_replace_callback('/\{\{([^}]+)\}\}/', function (array $matches) use ($context) {
            $key = trim($matches[1]);
            $resolved = data_get($context, $key);

            if ($resolved === null) {
                return '';
            }

            if (is_bool($resolved)) {
                return $resolved ? 'true' : 'false';
            }

            if (is_scalar($resolved)) {
                return (string) $resolved;
            }

            return json_encode($resolved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }, $value);
    }
}
