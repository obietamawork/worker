<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Satu panggilan chat completions OpenRouter yang wajib menjawab JSON sesuai schema ketat (rancangan Plan 5).
 * Pola galatnya sama dengan OpenRouterSearch: key ditolak dan saldo habis menghentikan proses.
 */
final class OpenRouterChat
{
    public const URL = 'https://openrouter.ai/api/v1/chat/completions';

    /** @param array<string, mixed> $schema */
    public function json(string $model, string $system, string $user, string $schemaName, array $schema): JsonReply
    {
        $key = config('services.openrouter.key');
        if (! is_string($key) || trim($key) === '') {
            throw new AiStopException('API key OpenRouter belum diisi di web/.env.');
        }

        try {
            $response = Http::withToken(trim($key))
                ->withHeaders(['X-Title' => 'Asisten Lamaran'])
                ->acceptJson()
                ->timeout(60)
                ->post(self::URL, [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => $schemaName, 'strict' => true, 'schema' => $schema],
                    ],
                    'temperature' => 0,
                    'max_tokens' => 1000,
                    'usage' => ['include' => true],
                ]);
        } catch (ConnectionException) {
            throw new AiCallException('Tidak bisa terhubung ke OpenRouter.');
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];
        $cost = (float) (is_numeric($body['usage']['cost'] ?? null) ? $body['usage']['cost'] : 0);

        match (true) {
            $response->status() === 401 => throw new AiStopException('API key OpenRouter ditolak (HTTP 401). Periksa OPENROUTER_API_KEY di web/.env.', $cost),
            $response->status() === 402 => throw new AiStopException('Saldo OpenRouter habis (HTTP 402).', $cost),
            // Galat permintaan (4xx) biasanya tetap, mis. model tidak mendukung json_schema; pesannya disimpan supaya terbaca.
            $response->clientError() && isset($body['error']) => throw new AiCallException("Analisis gagal (HTTP {$response->status()}): ".$this->errorMessage($body['error']), $cost),
            $response->failed() => throw new AiCallException("Analisis gagal (HTTP {$response->status()}).", $cost),
            isset($body['error']) => throw new AiCallException('OpenRouter mengembalikan galat: '.$this->errorMessage($body['error']), $cost),
            default => null,
        };

        $content = $body['choices'][0]['message']['content'] ?? null;
        $data = is_string($content) ? json_decode($this->stripFence($content), true) : null;
        if (! is_array($data) || array_is_list($data)) {
            throw new AiCallException('Jawaban AI bukan JSON yang sah.', $cost);
        }

        return new JsonReply($data, $cost);
    }

    /** Sebagian model membungkus JSON dengan ```json ... ``` walau diminta schema. */
    private function stripFence(string $content): string
    {
        $content = trim($content);

        return preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $content, $m) ? $m[1] : $content;
    }

    private function errorMessage(mixed $error): string
    {
        if (is_array($error) && is_string($error['message'] ?? null) && trim($error['message']) !== '') {
            return mb_substr(trim($error['message']), 0, 200);
        }

        return is_string($error) && trim($error) !== '' ? mb_substr(trim($error), 0, 200) : 'tanpa pesan';
    }
}
