<?php

namespace Tests\Feature\Vacancies;

use App\Jobs\AnalyzeVacancies;
use App\Models\AiCall;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Models\VacancyRun;
use App\Profile\ProfileImporter;
use App\Settings\AiSettings;
use App\Vacancies\Analysis\AnalysisRunner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\Support\FakeOpenRouterChat;
use Tests\Support\FakeOpenRouterSearch;
use Tests\TestCase;

class AnalysisRunTest extends TestCase
{
    use ReadsProfileFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00', 'Asia/Jakarta'));
        config(['services.openrouter.key' => 'test-key']);
        AiSettings::save(['enabled' => true]);
        ProfileSnapshot::create(['data' => app(ProfileImporter::class)->read($this->fixtureDir())->toArray(), 'imported_at' => now()]);
    }

    private function vacancy(array $attributes = []): Vacancy
    {
        return VacancyAnalyzerTest::makeVacancy($attributes);
    }

    private function analysed(Vacancy $v, string $status = 'ok', float $cost = 0.0002, array $result = ['score' => 50]): void
    {
        VacancyAnalysis::create(['vacancy_id' => $v->id, 'status' => $status, 'model' => 'm/x', 'cost' => $cost, 'result' => $status === 'ok' ? $result : null]);
    }

    private function replyOk(array $overrides = []): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::reply(VacancyAnalyzerTest::answer($overrides))]);
    }

    /** @param ?array<string, mixed> $summary */
    private function runAnalysis(?array $summary = null): VacancyRun
    {
        $run = VacancyRun::create(['kind' => 'analisis', 'status' => 'queued', 'summary' => $summary]);
        app(AnalysisRunner::class)->run($run);

        return $run->fresh();
    }

    public function test_massal_hanya_lowongan_layak_dianalisis(): void
    {
        $ok = $this->vacancy();
        $this->vacancy(['hidden_reason' => 'Tidak tertarik', 'hidden_at' => now()]);
        $this->vacancy(['deadline' => '2026-12-10']);
        $this->vacancy(['read_status' => 'gagal', 'ad_text' => null]);
        $this->vacancy(['ad_text' => "  \n "]);
        $this->analysed($this->vacancy());
        $this->replyOk();

        $run = $this->runAnalysis();

        Http::assertSentCount(1);
        $this->assertSame('ok', $ok->fresh()->analysis->status);
        $this->assertSame('done', $run->status);
        $this->assertSame(['analyzed' => 1, 'failed' => 0, 'cost' => 0.0002], $run->summary);
        $this->assertSame('1 lowongan dianalisis, biaya US$0.0002.', $run->message);
    }

    public function test_gagal_tanpa_biaya_dicoba_lagi_yang_berbiaya_tidak(): void
    {
        $free = $this->vacancy();
        $this->analysed($free, 'gagal', 0.0);
        $paid = $this->vacancy();
        $this->analysed($paid, 'gagal', 0.0001);
        $this->replyOk();

        $this->runAnalysis();

        Http::assertSentCount(1);
        $this->assertSame('ok', $free->fresh()->analysis->status);
        $this->assertSame('gagal', $paid->fresh()->analysis->status);
    }

    public function test_batas_waktu_terdekat_dulu_dan_batas_per_proses(): void
    {
        AiSettings::save(['analysis_per_run' => 2]);
        $late = $this->vacancy(['deadline' => '2026-12-30']);
        $none = $this->vacancy();
        $soon = $this->vacancy(['deadline' => '2026-12-15']);
        $this->replyOk();

        $this->runAnalysis();

        Http::assertSentCount(2);
        $this->assertEqualsCanonicalizing([$late->id, $soon->id], VacancyAnalysis::pluck('vacancy_id')->all());
        $this->assertNull($none->fresh()->analysis);
    }

    public function test_batas_per_hari(): void
    {
        AiSettings::save(['analysis_per_day' => 3]);
        foreach (range(1, 2) as $i) {
            AiCall::create(['query' => "#{$i}", 'engine' => AiCall::ANALYSIS_ENGINE, 'model' => 'm/x', 'cost' => 0.0002, 'status' => 'ok']);
        }
        AiCall::create(['query' => 'kueri', 'engine' => 'parallel', 'model' => 'm/x', 'cost' => 0.001, 'status' => 'ok']);
        $this->vacancy();
        $this->vacancy();
        $this->replyOk();

        $this->runAnalysis();
        Http::assertSentCount(1);

        $run = $this->runAnalysis();
        Http::assertSentCount(1);
        $this->assertSame('Batas analisis hari ini sudah habis (3).', $run->message);
    }

    public function test_satu_lowongan_menganalisis_ulang(): void
    {
        $v = $this->vacancy();
        $this->analysed($v);
        $other = $this->vacancy();
        $this->replyOk(['skor' => 80]);

        $run = $this->runAnalysis(['vacancy_id' => $v->id]);

        Http::assertSentCount(1);
        $this->assertSame(80, $v->fresh()->analysis->result['score']);
        $this->assertNull($other->fresh()->analysis);
        $this->assertSame($v->id, $run->summary['vacancy_id']);
        $this->assertSame('1 lowongan dianalisis, biaya US$0.0002.', $run->message);
    }

    public function test_satu_lowongan_tanpa_isi_iklan(): void
    {
        $v = $this->vacancy(['ad_text' => null]);
        Http::fake();

        $run = $this->runAnalysis(['vacancy_id' => $v->id]);

        Http::assertNothingSent();
        $this->assertSame('Isi iklan belum terbaca, jadi tidak bisa dianalisis.', $run->message);
    }

    public function test_kunci_ditolak_menghentikan_proses(): void
    {
        $this->vacancy();
        $this->vacancy();
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(401)]);

        $run = $this->runAnalysis();

        Http::assertSentCount(1);
        $this->assertSame('done', $run->status);
        $this->assertStringContainsString('HTTP 401', $run->message);
        $this->assertSame(0, VacancyAnalysis::count());
    }

    public function test_mode_ai_mati_tidak_memanggil(): void
    {
        AiSettings::save(['enabled' => false]);
        $this->vacancy();
        Http::fake();

        $run = $this->runAnalysis();

        Http::assertNothingSent();
        $this->assertSame('Mode AI belum dinyalakan di Pengaturan.', $run->message);
    }

    public function test_tanpa_profil_tidak_memanggil(): void
    {
        ProfileSnapshot::query()->delete();
        $this->vacancy();
        Http::fake();

        $this->assertSame('Impor profil dulu di Pengaturan.', $this->runAnalysis()->message);
        Http::assertNothingSent();
    }

    public function test_tidak_ada_lowongan(): void
    {
        Http::fake();

        $this->assertSame('Tidak ada lowongan yang perlu dianalisis.', $this->runAnalysis()->message);
    }

    public function test_pesan_ringkasan(): void
    {
        $this->vacancy();
        $this->vacancy();
        Http::fake(['openrouter.ai/*' => Http::sequence()
            ->push(FakeOpenRouterChat::body(json_encode(VacancyAnalyzerTest::answer())))
            ->push(['error' => ['message' => 'galat 500']], 500),
        ]);

        $run = $this->runAnalysis();

        $this->assertSame(['analyzed' => 2, 'failed' => 1, 'cost' => 0.0002], $run->summary);
        $this->assertSame('2 lowongan dianalisis (1 gagal: Analisis gagal (HTTP 500).), biaya US$0.0002.', $run->message);
    }

    public function test_tombol_analisis_massal(): void
    {
        Queue::fake();
        AiSettings::save(['enabled' => false]);
        $this->post('/lowongan/analisis')->assertSessionHas('flash.error', 'Mode AI belum dinyalakan di Pengaturan.');

        AiSettings::save(['enabled' => true]);
        config(['services.openrouter.key' => '']);
        $this->post('/lowongan/analisis')->assertSessionHas('flash.error', 'API key OpenRouter belum diisi di web/.env.');

        config(['services.openrouter.key' => 'test-key']);
        ProfileSnapshot::query()->delete();
        $this->post('/lowongan/analisis')->assertSessionHas('flash.error', 'Impor profil dulu di Pengaturan.');
        Queue::assertNothingPushed();

        ProfileSnapshot::create(['data' => app(ProfileImporter::class)->read($this->fixtureDir())->toArray(), 'imported_at' => now()]);
        $this->post('/lowongan/analisis')->assertSessionHas('flash.success', 'Analisis AI dimulai.');
        $this->post('/lowongan/analisis')->assertSessionHas('flash.error', 'Proses masih berjalan.');
        Queue::assertPushed(AnalyzeVacancies::class, 1);
    }

    public function test_tombol_analisis_satu_lowongan(): void
    {
        Queue::fake();
        $empty = $this->vacancy(['ad_text' => null]);
        $this->post("/lowongan/{$empty->id}/analisis")->assertSessionHas('flash.error', 'Isi iklan belum terbaca, jadi tidak bisa dianalisis.');

        $v = $this->vacancy();
        $this->post("/lowongan/{$v->id}/analisis")->assertSessionHas('flash.success', 'Analisis AI dimulai.');

        Queue::assertPushed(AnalyzeVacancies::class, 1);
        $this->assertSame(['vacancy_id' => $v->id], VacancyRun::sole()->summary);
    }

    public function test_halaman_lowongan_menghitung_yang_menunggu(): void
    {
        $this->vacancy();
        $this->vacancy();
        $this->vacancy();
        $this->analysed($this->vacancy());

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('analysis', ['pending' => 3, 'estimate' => '±US$0,0009'])
            ->where('runs.analisis', null));

        AiSettings::save(['analysis_per_run' => 2]);
        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->where('analysis', ['pending' => 2, 'estimate' => '±US$0,0006']));
    }

    public function test_tombol_analisis_terblokir_batas_harian_dan_profil_kosong(): void
    {
        Queue::fake();
        $v = $this->vacancy();
        AiSettings::save(['analysis_per_day' => 1]);
        AiCall::create(['query' => '#1', 'engine' => AiCall::ANALYSIS_ENGINE, 'model' => 'm/x', 'cost' => 0.0002, 'status' => 'ok']);

        $this->post("/lowongan/{$v->id}/analisis")->assertSessionHas('flash.error', 'Batas analisis hari ini sudah habis (1).');
        $this->post('/lowongan/analisis')->assertSessionHas('flash.error', 'Batas analisis hari ini sudah habis (1).');

        AiSettings::save(['analysis_per_day' => 100]);
        $data = ProfileSnapshot::current()->toArray();
        $data['cv'] = null;
        $data['bank_jawaban'] = null;
        ProfileSnapshot::query()->delete();
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $this->post("/lowongan/{$v->id}/analisis")->assertSessionHas('flash.error', 'Profil belum memuat CV atau Bank Jawaban. Jalankan Impor ulang.');
        Queue::assertNothingPushed();
    }

    public function test_detail_menampilkan_proses_terakhir_lowongan_itu(): void
    {
        $v = $this->vacancy();
        $other = $this->vacancy();
        VacancyRun::create(['kind' => 'analisis', 'status' => 'done', 'summary' => ['analyzed' => 0, 'vacancy_id' => $v->id], 'message' => 'Kunci OpenRouter ditolak.', 'finished_at' => now()]);
        VacancyRun::create(['kind' => 'analisis', 'status' => 'done', 'summary' => ['analyzed' => 1, 'vacancy_id' => $other->id], 'message' => '1 lowongan dianalisis, biaya US$0.0004.', 'finished_at' => now()]);
        VacancyRun::create(['kind' => 'analisis', 'status' => 'done', 'summary' => ['analyzed' => 3], 'message' => '3 lowongan dianalisis, biaya US$0.0010.', 'finished_at' => now()]);

        $this->get("/lowongan/{$v->id}")->assertInertia(fn (Assert $p) => $p->where('analysis_run', ['status' => 'done', 'message' => 'Kunci OpenRouter ditolak.']));
        $this->get("/lowongan/{$this->vacancy()->id}")->assertInertia(fn (Assert $p) => $p->where('analysis_run', null));
    }

    public function test_lowongan_baru_didahulukan_dari_coba_ulang(): void
    {
        $retry = $this->vacancy(['deadline' => '2026-12-12']);
        $this->analysed($retry, 'gagal', 0.0);
        $fresh = $this->vacancy(['deadline' => '2026-12-20']);

        $this->assertSame([$fresh->id, $retry->id], AnalysisRunner::eligible()->pluck('id')->all());
    }
}
