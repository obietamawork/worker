<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** Jawaban palsu OpenRouter Responses API dengan web search, sesuai bentuk yang terlihat di spike. */
final class FakeOpenRouterSearch
{
    /** @param list<array{url: string, title?: string, snippet?: string}> $results */
    public static function reply(array $results, float $cost = 0.0011, int $searches = 1): PromiseInterface
    {
        $annotations = array_map(fn (array $r) => [
            'type' => 'url_citation',
            'url' => $r['url'],
            'title' => $r['title'] ?? '',
            'content' => $r['snippet'] ?? '',
            'start_index' => 0,
            'end_index' => 0,
        ], $results);

        return Http::response([
            'id' => 'resp_test',
            'object' => 'response',
            'status' => 'completed',
            'output' => [
                ['type' => 'web_search_call', 'id' => 'ws_test', 'status' => 'completed'],
                ['type' => 'message', 'role' => 'assistant', 'content' => [
                    ['type' => 'output_text', 'text' => 'selesai', 'annotations' => $annotations],
                ]],
            ],
            'usage' => [
                'input_tokens' => 120,
                'output_tokens' => 3,
                'cost' => $cost,
                'server_tool_use_details' => ['web_search_requests' => $searches],
            ],
        ]);
    }

    public static function error(int $status): PromiseInterface
    {
        return Http::response(['error' => ['code' => $status, 'message' => "galat {$status}"]], $status);
    }

    /** @return array<string, mixed> */
    public static function sent(Request $request): array
    {
        return json_decode($request->body(), true);
    }

    public static function isOpenRouter(Request $request): bool
    {
        return str_starts_with($request->url(), 'https://openrouter.ai/');
    }
}
