<?php

namespace Tests\Feature\Vacancies;

use App\Ai\AiCallException;
use App\Ai\AiStopException;
use App\Ai\OpenRouterSearch;
use App\Settings\AiSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeOpenRouterSearch;
use Tests\TestCase;

class OpenRouterSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.openrouter.key' => 'test-key']);
    }

    private function settings(string $engine = 'parallel'): AiSettings
    {
        return new AiSettings(true, 'mistralai/mistral-nemo', $engine, 10, 30, AiSettings::DEFAULT_BLOCKED);
    }

    public function test_isi_permintaan(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::reply([])]);

        (new OpenRouterSearch)->search('lowongan software engineer fresh graduate Semarang', $this->settings());

        Http::assertSent(function (Request $request) {
            $body = FakeOpenRouterSearch::sent($request);
            $parameters = $body['tools'][0]['parameters'];

            return $request->url() === 'https://openrouter.ai/api/v1/responses'
                && $request->method() === 'POST'
                && $request->header('Authorization')[0] === 'Bearer test-key'
                && $request->header('X-Title')[0] === 'Asisten Lamaran'
                && $body['model'] === 'mistralai/mistral-nemo'
                && $body['tools'][0]['type'] === 'openrouter:web_search'
                && $parameters['engine'] === 'parallel'
                && $parameters['mode'] === 'fast'
                && $parameters['max_results'] === 10
                && $parameters['search_context_size'] === 'low'
                && $parameters['excluded_domains'] === AiSettings::DEFAULT_BLOCKED
                && $body['max_tool_calls'] === 1
                && $body['tool_choice'] === 'required'
                && $body['max_output_tokens'] === 100
                && str_contains($body['input'], '"lowongan software engineer fresh graduate Semarang"');
        });
    }

    public function test_perplexity_tanpa_mode(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::reply([])]);

        (new OpenRouterSearch)->search('kueri', $this->settings('perplexity'));

        Http::assertSent(fn (Request $request) => ! array_key_exists('mode', FakeOpenRouterSearch::sent($request)['tools'][0]['parameters'])
            && FakeOpenRouterSearch::sent($request)['tools'][0]['parameters']['engine'] === 'perplexity');
    }

    public function test_hasil_dari_anotasi(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::reply([
            ['url' => 'https://career.contoh.test/jobs/1', 'title' => 'Programmer', 'snippet' => 'Dicari programmer'],
            ['url' => 'https://karir.lain.test/lowongan/2', 'title' => 'Sales'],
            ['url' => 'https://career.contoh.test/jobs/1', 'title' => 'Programmer (lagi)'],
        ])]);

        $result = (new OpenRouterSearch)->search('kueri', $this->settings());

        $this->assertSame([
            ['url' => 'https://career.contoh.test/jobs/1', 'title' => 'Programmer', 'snippet' => 'Dicari programmer'],
            ['url' => 'https://karir.lain.test/lowongan/2', 'title' => 'Sales', 'snippet' => ''],
        ], $result->results);
        $this->assertSame(0.0011, $result->cost);
        $this->assertSame(1, $result->searches);
    }

    /** @return array<string, array{int, string}> */
    public static function stops(): array
    {
        return [
            '401' => [401, 'API key OpenRouter ditolak (HTTP 401). Periksa OPENROUTER_API_KEY di web/.env.'],
            '402' => [402, 'Saldo OpenRouter habis (HTTP 402).'],
        ];
    }

    #[DataProvider('stops')]
    public function test_401_dan_402_menghentikan(int $status, string $message): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error($status)]);

        $this->expectException(AiStopException::class);
        $this->expectExceptionMessage($message);

        (new OpenRouterSearch)->search('kueri', $this->settings());
    }

    /** @return array<string, array{int}> */
    public static function callFailures(): array
    {
        return ['429' => [429], '500' => [500]];
    }

    #[DataProvider('callFailures')]
    public function test_429_dan_500_satu_panggilan_gagal(int $status): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error($status)]);

        $this->expectException(AiCallException::class);
        $this->expectExceptionMessage("Pencarian gagal (HTTP {$status}).");

        (new OpenRouterSearch)->search('kueri', $this->settings());
    }

    public function test_koneksi_gagal(): void
    {
        Http::fake(['openrouter.ai/*' => Http::failedConnection()]);

        $this->expectException(AiCallException::class);
        $this->expectExceptionMessage('Tidak bisa terhubung ke OpenRouter.');

        (new OpenRouterSearch)->search('kueri', $this->settings());
    }

    public function test_200_berisi_error(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'provider down'], 'usage' => ['cost' => 0.0002]])]);

        try {
            (new OpenRouterSearch)->search('kueri', $this->settings());
            $this->fail('Galat di dalam jawaban 200 harus menjadi AiCallException.');
        } catch (AiCallException $e) {
            $this->assertSame('OpenRouter mengembalikan galat: provider down', $e->getMessage());
            $this->assertSame(0.0002, $e->cost);
        }
    }

    public function test_tanpa_anotasi(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response([
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'selesai']]]],
            'usage' => ['cost' => 0.0009],
        ])]);

        $result = (new OpenRouterSearch)->search('kueri', $this->settings());

        $this->assertSame([], $result->results);
        $this->assertSame(0.0009, $result->cost);
        $this->assertSame(0, $result->searches);
    }

    public function test_kunci_kosong(): void
    {
        config(['services.openrouter.key' => '']);
        Http::fake();

        try {
            (new OpenRouterSearch)->search('kueri', $this->settings());
            $this->fail('Tanpa API key harus berhenti.');
        } catch (AiStopException $e) {
            $this->assertSame('API key OpenRouter belum diisi di web/.env.', $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
