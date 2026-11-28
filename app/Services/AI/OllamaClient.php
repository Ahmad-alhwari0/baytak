<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Throwable;

class OllamaClient
{
    public function complete(string $system, string $input, bool $json = false): ?string
    {
        $payload = [
            'model' => config('baytak_ai.model'),
            'stream' => false,
            'think' => false,
            'keep_alive' => '5m',
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $input],
            ],
            'options' => [
                'temperature' => 0,
                'num_ctx' => 32768,
                'num_predict' => $json ? 512 : 16,
            ],
        ];

        if ($json) {
            $payload['format'] = 'json';
        }

        try {
            $url = rtrim(config('baytak_ai.url'), '/').'/api/chat';
            $timeout = max(5, min(90, (int) config('baytak_ai.timeout')));

            $response = Http::asJson()
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout($timeout)
                ->withOptions(['allow_redirects' => false])
                ->post($url, $payload);

            if (!$response->successful() || $response->json('done') !== true) {
                return null;
            }

            $content = $response->json('message.content');

            return is_string($content) ? trim($content) : null;
        } catch (Throwable) {
            // Do not log raw conversations or model response bodies.
            return null;
        }
    }
}
