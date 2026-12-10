<?php

namespace Tests\Feature\Vacancies;

use App\Jobs\SearchWithAi;
use App\Models\AiCall;
use App\Models\SearchKeyword;
use App\Models\Vacancy;
use App\Models\VacancyRun;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use App\Vacancies\Searching\AiSearchRunner;
use App\Vacancies\Searching\KeywordPicker;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\FakesJobPages;
use Tests\Support\FakeOpenRouterSearch;
use Tests\TestCase;

class AiSearchRunTest extends TestCase
{
    use FakesJobPages, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->useQuickFetcher();
        config(['services.openrouter.key' => 'test-key']);
        AiSettings::save(['enabled' => true]);

        SearchKeyword::query()->update(['active' => false]);
        foreach (['kueri satu', 'kueri dua', 'kueri tiga'] as $query) {
            SearchKeyword::create(['query' => $query, 'active' => true]);
        }
    }

    /** @param list<mixed> $openRouterReplies */
    private function fake(array $openRouterReplies): void
    {
        $sequence = Http::sequence();
        foreach ($openRouterReplies as $reply) {
            $sequence->pushResponse($reply);
        }

        Http::fake([
            'openrouter.ai/*' => $sequence,
            '*/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => $this->htmlResponse($this->jobPage()),
            'karir.lain.test/*' => $this->htmlResponse($this->jobPage(['title' => 'Sales Executive', 'hiringOrganization' => 'PT Lain'])),
        ]);
    }

    private function runSearch(): VacancyRun
    {
        $run = VacancyRun::create(['kind' => 'ai', 'status' => 'queued']);
        app(AiSearchRunner::class)->run($run);

        return $run->refresh();
    }

    /** @return list<string> */
    private function sentQueries(): array
    {
        return Http::recorded(fn (Request $request) => FakeOpenRouterSearch::isOpenRouter($request))
            ->map(fn (array $pair) => preg_match('/"([^"]+)"/', FakeOpenRouterSearch::sent($pair[0])['input'], $m) ? $m[1] : '')
            ->values()
            ->all();
    }

    private function openRouterCalls(): int
    {
        return Http::recorded(fn (Request $request) => FakeOpenRouterSearch::isOpenRouter($request))->count();
    }

    public function test_kata_kunci_paling_lama_dulu_dan_jeda_3_hari(): void
    {
        SearchKeyword::where('query', 'kueri dua')->update(['last_used_at' => now()->subDay()]);
        SearchKeyword::where('query', 'kueri satu')->update(['last_used_at' => now()->subDays(4)]);

        $picked = app(KeywordPicker::class)->pick(10, CarbonImmutable::now());
        $this->assertSame(['kueri tiga', 'kueri satu'], $picked->pluck('query')->all());

        $this->fake([FakeOpenRouterSearch::reply([]), FakeOpenRouterSearch::reply([])]);
        $this->runSearch();
        $this->assertSame(['kueri tiga', 'kueri satu'], $this->sentQueries());
        $this->assertNotNull(SearchKeyword::where('query', 'kueri tiga')->value('last_used_at'));
    }

    public function test_batas_per_proses(): void
    {
        AiSettings::save(['per_run' => 2]);
        $this->fake([FakeOpenRouterSearch::reply([]), FakeOpenRouterSearch::reply([]), FakeOpenRouterSearch::reply([])]);

        $run = $this->runSearch();

        $this->assertSame(2, $this->openRouterCalls());
        $this->assertSame(2, $run->summary['queries']);
    }

    public function test_batas_harian(): void
    {
        for ($i = 0; $i < 30; $i++) {
            AiCall::create(['query' => "q{$i}", 'engine' => 'parallel', 'model' => 'm', 'cost' => 0.001, 'status' => 'ok']);
        }
        Http::fake();

        $run = $this->runSearch();

        $this->assertSame('done', $run->status);
        $this->assertSame('Batas pencarian hari ini sudah habis (30).', $run->message);
        Http::assertNothingSent();
    }

    public function test_url_lama_tidak_dibuka(): void
    {
        AiSettings::save(['per_run' => 1]);
        Vacancy::create(['url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'ai', 'read_status' => 'ok']);
        $this->fake([FakeOpenRouterSearch::reply([['url' => 'https://career.contoh.test/jobs/1?utm_source=x', 'title' => 'Lama']])]);

        $run = $this->runSearch();

        $this->assertSame(1, $run->summary['known']);
        Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://career.contoh.test/'));
    }

    public function test_biaya_tersimpan(): void
    {
        AiSettings::save(['per_run' => 2]);
        $this->fake([
            FakeOpenRouterSearch::reply([['url' => 'https://career.contoh.test/jobs/1', 'title' => 'Junior SE']]),
            FakeOpenRouterSearch::reply([]),
        ]);

        $run = $this->runSearch();

        $this->assertSame([0.0011, 0.0011], AiCall::orderBy('id')->pluck('cost')->all());
        $this->assertSame(['ok', 'ok'], AiCall::orderBy('id')->pluck('status')->all());
        $this->assertSame([1, 0], AiCall::orderBy('id')->pluck('results')->all());
        $this->assertSame($run->id, AiCall::first()->vacancy_run_id);
        $this->assertSame(0.0022, $run->summary['cost']);
        $this->assertSame(1, $run->summary['new']);
        $this->assertSame('done', $run->status);
        $this->assertSame('2 pencarian, 1 lowongan baru, biaya US$0.0022.', $run->message);
    }

    public function test_402_menghentikan_proses(): void
    {
        $this->fake([FakeOpenRouterSearch::error(402), FakeOpenRouterSearch::reply([])]);

        $run = $this->runSearch();

        $this->assertSame(1, AiCall::count());
        $this->assertSame('gagal', AiCall::first()->status);
        $this->assertSame('Saldo OpenRouter habis (HTTP 402).', AiCall::first()->error);
        $this->assertSame('done', $run->status);
        $this->assertSame('Saldo OpenRouter habis (HTTP 402).', $run->message);
        $this->assertSame(1, $this->openRouterCalls());
    }

    public function test_500_lanjut(): void
    {
        AiSettings::save(['per_run' => 2]);
        $this->fake([FakeOpenRouterSearch::error(500), FakeOpenRouterSearch::reply([])]);

        $run = $this->runSearch();

        $this->assertSame(['gagal', 'ok'], AiCall::orderBy('id')->pluck('status')->all());
        $this->assertSame('Pencarian gagal (HTTP 500).', AiCall::orderBy('id')->first()->error);
        $this->assertSame('done', $run->status);
        $this->assertSame('2 pencarian (1 gagal: Pencarian gagal (HTTP 500).), 0 lowongan baru, biaya US$0.0011.', $run->message);
    }

    public function test_model_tidak_mencari_dicatat_gagal(): void
    {
        // Terlihat pada data sungguhan: model kadang langsung menjawab "selesai" tanpa memanggil pencarian web.
        AiSettings::save(['per_run' => 1]);
        $this->fake([FakeOpenRouterSearch::reply([], 0.00002, 0)]);

        $run = $this->runSearch();

        $call = AiCall::sole();
        $this->assertSame('gagal', $call->status);
        $this->assertSame('Model tidak menjalankan pencarian web.', $call->error);
        $this->assertSame(0.00002, (float) $call->cost);
        $this->assertSame('1 pencarian (1 gagal: Model tidak menjalankan pencarian web.), 0 lowongan baru, biaya US$0.0000.', $run->message);
    }

    public function test_usul_pantau(): void
    {
        AiSettings::save(['per_run' => 1]);
        $this->fake([FakeOpenRouterSearch::reply([
            ['url' => 'https://career.contoh.test/jobs/1', 'title' => 'Junior SE'],
            ['url' => 'https://karir.lain.test/lowongan/2', 'title' => 'Sales'],
        ])]);
        WatchedPage::create(['url' => 'https://karir.lain.test/lowongan', 'company' => 'PT Lain']);

        $run = $this->runSearch();

        $this->assertSame(2, $run->summary['new']);
        $this->assertSame([['domain' => 'career.contoh.test', 'url' => 'https://career.contoh.test/jobs']], $run->summary['suggestions']);
    }

    public function test_mode_mati(): void
    {
        AiSettings::save(['enabled' => false]);
        Http::fake();

        $run = $this->runSearch();

        $this->assertSame('done', $run->status);
        $this->assertSame('Mode AI belum dinyalakan di Pengaturan.', $run->message);
        Http::assertNothingSent();
    }

    public function test_tanpa_kata_kunci_yang_siap(): void
    {
        SearchKeyword::query()->update(['last_used_at' => now()->subDay()]);
        Http::fake();

        $run = $this->runSearch();

        $this->assertSame('Semua kata kunci sudah dipakai dalam 3 hari terakhir.', $run->message);
        Http::assertNothingSent();
    }

    public function test_job_menandai_gagal_bila_ada_galat_tak_terduga(): void
    {
        Http::fake(['openrouter.ai/*' => fn () => throw new RuntimeException('Rusak di tengah jalan')]);
        $run = VacancyRun::create(['kind' => 'ai', 'status' => 'queued']);

        (new SearchWithAi($run->id))->handle(app(AiSearchRunner::class));

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame('Rusak di tengah jalan', $run->message);
    }
}
