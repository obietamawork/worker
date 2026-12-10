<?php

namespace App\Ai;

use App\Settings\AiSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Satu pencarian web murah lewat OpenRouter Responses API (rancangan Plan 4 5.5): AI hanya diminta
 * memanggil web search sekali; daftar URL diambil dari anotasi url_citation, bukan dari teks jawabannya.
 */
final class OpenRouterSearch
{
    public const URL = 'https://openrouter.ai/api/v1/responses';

    public function search(string $query, AiSettings $settings): SearchResult
    {
        $key = config('services.openrouter.key');
        if (! is_string($key) || trim($key) === '') {
            throw new AiStopException('API key OpenRouter belum diisi di web/.env.');
        }

        $parameters = [
            'engine' => $settings->engine,
            'mode' => $settings->engineMode(),
            'max_results' => 10,
            'search_context_size' => 'low',
            'excluded_domains' => $settings->blockedDomains,
        ];
        if ($parameters['mode'] === null) {
            unset($parameters['mode']);
        }

        try {
            $response = Http::withToken(trim($key))
                ->withHeaders(['X-Title' => 'Asisten Lamaran'])
                ->acceptJson()
                ->timeout(60)
                ->post(self::URL, [
                    'model' => $settings->model,
                    'input' => 'Panggil web search satu kali dengan kueri persis: "'.$query.'". Setelah itu balas hanya dengan kata: selesai',
                    'tools' => [['type' => 'openrouter:web_search', 'parameters' => $parameters]],
                    'max_tool_calls' => 1,
                    // Tanpa ini model kadang langsung menjawab "selesai" tanpa mencari (terlihat pada data sungguhan).
                    'tool_choice' => 'required',
                    'max_output_tokens' => 100,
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
            $response->failed() => throw new AiCallException("Pencarian gagal (HTTP {$response->status()}).", $cost),
            isset($body['error']) => throw new AiCallException('OpenRouter mengembalikan galat: '.$this->errorMessage($body['error']), $cost),
            default => null,
        };

        return new SearchResult($this->citations($body), $cost, (int) ($body['usage']['server_tool_use_details']['web_search_requests'] ?? 0));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array{url: string, title: string, snippet: string}>
     */
    private function citations(array $body): array
    {
        $results = [];
        foreach ((array) ($body['output'] ?? []) as $output) {
            foreach ((array) (is_array($output) ? ($output['content'] ?? []) : []) as $content) {
                foreach ((array) (is_array($content) ? ($content['annotations'] ?? []) : []) as $annotation) {
                    if (! is_array($annotation) || ($annotation['type'] ?? null) !== 'url_citation' || ! is_string($annotation['url'] ?? null)) {
                        continue;
                    }
                    $url = trim($annotation['url']);
                    if ($url === '' || isset($results[$url])) {
                        continue;
                    }
                    $results[$url] = [
                        'url' => $url,
                        'title' => is_string($annotation['title'] ?? null) ? trim($annotation['title']) : '',
                        'snippet' => is_string($annotation['content'] ?? null) ? trim($annotation['content']) : '',
                    ];
                }
            }
        }

        return array_values($results);
    }

    private function errorMessage(mixed $error): string
    {
        if (is_array($error) && is_string($error['message'] ?? null) && trim($error['message']) !== '') {
            return mb_substr(trim($error['message']), 0, 200);
        }

        return is_string($error) && trim($error) !== '' ? mb_substr(trim($error), 0, 200) : 'tanpa pesan';
    }
}
