<?php

namespace Tests\Feature\Vacancies;

use App\Ai\AiCallException;
use App\Ai\AiStopException;
use App\Ai\JsonReply;
use App\Ai\OpenRouterChat;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeOpenRouterChat;
use Tests\Support\FakeOpenRouterSearch;
use Tests\TestCase;

class OpenRouterChatTest extends TestCase
{
    private const SCHEMA = [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['a'],
        'properties' => ['a' => ['type' => 'integer']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.openrouter.key' => 'test-key']);
    }

    private function ask(): JsonReply
    {
        return app(OpenRouterChat::class)->json('google/gemini-2.5-flash-lite', 'aturan sistem', 'isi pesan', 'analisis_lowongan', self::SCHEMA);
    }

    public function test_permintaan_memakai_schema_ketat_dan_biaya_dibaca(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::reply(['a' => 1], 0.00021)]);

        $reply = $this->ask();

        $this->assertSame(['a' => 1], $reply->data);
        $this->assertSame(0.00021, $reply->cost);
        Http::assertSent(function (Request $request) {
            $body = FakeOpenRouterSearch::sent($request);

            return $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $body['model'] === 'google/gemini-2.5-flash-lite'
                && $body['messages'] === [['role' => 'system', 'content' => 'aturan sistem'], ['role' => 'user', 'content' => 'isi pesan']]
                && $body['response_format']['type'] === 'json_schema'
                && $body['response_format']['json_schema']['name'] === 'analisis_lowongan'
                && $body['response_format']['json_schema']['strict'] === true
                && $body['response_format']['json_schema']['schema'] === self::SCHEMA
                && $body['temperature'] === 0
                && $body['max_tokens'] === 1000
                && $body['usage'] === ['include' => true];
        });
    }

    public function test_jawaban_bukan_json_gagal_dengan_biaya(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::content('maaf, saya tidak bisa', 0.0001)]);

        try {
            $this->ask();
            $this->fail('Seharusnya gagal.');
        } catch (AiCallException $e) {
            $this->assertSame('Jawaban AI bukan JSON yang sah.', $e->getMessage());
            $this->assertSame(0.0001, $e->cost);
        }
    }

    public function test_kunci_ditolak_menghentikan(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(401)]);

        $this->expectException(AiStopException::class);
        $this->expectExceptionMessage('API key OpenRouter ditolak (HTTP 401)');
        $this->ask();
    }

    public function test_saldo_habis_menghentikan(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(402)]);

        $this->expectException(AiStopException::class);
        $this->expectExceptionMessage('Saldo OpenRouter habis (HTTP 402).');
        $this->ask();
    }

    public function test_galat_server_gagal_satu(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(500)]);

        $this->expectException(AiCallException::class);
        $this->expectExceptionMessage('Analisis gagal (HTTP 500).');
        $this->ask();
    }

    public function test_galat_di_badan_jawaban(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'model tidak mendukung schema']])]);

        $this->expectException(AiCallException::class);
        $this->expectExceptionMessage('OpenRouter mengembalikan galat: model tidak mendukung schema');
        $this->ask();
    }

    public function test_tanpa_kunci_menghentikan(): void
    {
        config(['services.openrouter.key' => '']);
        Http::fake();

        try {
            $this->ask();
            $this->fail('Seharusnya berhenti.');
        } catch (AiStopException $e) {
            $this->assertSame('API key OpenRouter belum diisi di web/.env.', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_galat_permintaan_menyimpan_pesan_openrouter(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(400)]);

        $this->expectException(AiCallException::class);
        $this->expectExceptionMessage('Analisis gagal (HTTP 400): galat 400');
        $this->ask();
    }
}
