<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/** Jawaban palsu OpenRouter chat completions dengan JSON schema, sesuai bentuk yang terlihat di spike Plan 5. */
final class FakeOpenRouterChat
{
    /** @param array<string, mixed> $data isi JSON yang "ditulis" model */
    public static function reply(array $data, float $cost = 0.0002): PromiseInterface
    {
        return Http::response(self::body(json_encode($data, JSON_UNESCAPED_UNICODE), $cost));
    }

    /** Jawaban dengan teks bebas sebagai isi pesan, mis. yang bukan JSON. */
    public static function content(string $content, float $cost = 0.0002): PromiseInterface
    {
        return Http::response(self::body($content, $cost));
    }

    /** Badan jawaban chat completions, untuk Http::sequence()->push(). */
    public static function body(string $content, float $cost = 0.0002): array
    {
        return [
            'id' => 'gen-test',
            'object' => 'chat.completion',
            'model' => 'google/gemini-2.5-flash-lite',
            'choices' => [
                ['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $content]],
            ],
            'usage' => ['prompt_tokens' => 1500, 'completion_tokens' => 300, 'total_tokens' => 1800, 'cost' => $cost],
        ];
    }
}
