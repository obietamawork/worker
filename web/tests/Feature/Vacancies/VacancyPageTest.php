<?php

namespace Tests\Feature\Vacancies;

use App\Applications\ApplicationStatus;
use App\Jobs\CheckWatchedPages;
use App\Jobs\SearchWithAi;
use App\Models\Application;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Models\VacancyRun;
use App\Profile\ProfileImporter;
use App\Settings\AiSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class VacancyPageTest extends TestCase
{
    use ReadsProfileFixtures, RefreshDatabase;

    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->today = CarbonImmutable::parse('2026-12-11', 'Asia/Jakarta');
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00', 'Asia/Jakarta'));
    }

    private function withProfile(): void
    {
        ProfileSnapshot::create(['data' => app(ProfileImporter::class)->read($this->fixtureDir())->toArray(), 'imported_at' => now()]);
    }

    /** @param array<string, mixed> $attributes */
    private function vacancy(array $attributes = []): Vacancy
    {
        static $n = 0;
        $n++;

        return Vacancy::create(array_merge([
            'url' => "https://career.contoh.test/jobs/{$n}",
            'domain' => 'career.contoh.test',
            'source' => 'pantauan',
            'company' => "PT Contoh {$n}",
            'position' => 'Junior Software Engineer',
            'read_status' => 'ok',
            'facts' => [],
        ], $attributes));
    }

    /** @param array<string, mixed> $result */
    private function analysis(Vacancy $vacancy, array $result = [], string $status = 'ok', ?string $error = null): void
    {
        VacancyAnalysis::create([
            'vacancy_id' => $vacancy->id,
            'status' => $status,
            'model' => 'google/gemini-2.5-flash-lite',
            'cost' => 0.0002,
            'error' => $error,
            'result' => $status !== 'ok' ? null : array_merge([
                'location' => null, 'salary' => null, 'deadline' => null, 'ipk_min' => null, 'age_max' => null,
                'experience_min' => null, 'grad_years' => null, 'major' => ['verdict' => 'ragu', 'quote' => null, 'reason' => ''],
                'scam' => [], 'role' => 'IT/AI', 'score' => 82, 'score_reason' => 'Berpengalaman PHP.',
                'company_fact' => null, 'sentence_id' => null, 'sentence_en' => null,
            ], $result),
        ]);
    }

    public function test_fakta_ai_hanya_mengisi_yang_kosong(): void
    {
        $this->withProfile();
        $vacancy = $this->vacancy(['location' => 'Solo', 'facts' => ['ipk_min' => 3.0]]);
        $this->analysis($vacancy, ['location' => 'Semarang', 'salary' => 'Rp5.000.000', 'ipk_min' => 2.75, 'age_max' => 25, 'deadline' => '2026-12-16']);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.location', 'Solo')
            ->where('vacancies.0.salary', 'Rp5.000.000')
            ->where('vacancies.0.deadline', '2026-12-16')
            ->where('vacancies.0.days_left', 5)
            ->where('vacancies.0.ai_fields', ['salary', 'deadline', 'age_max'])
            ->where('vacancies.0.checks.0.detail', 'Minimal 3,00 · IPK Anda 3,40')
            ->where('vacancies.0.checks.1.key', 'usia'));

        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p
            ->where('vacancy.facts.ipk_min', 3)
            ->where('vacancy.facts.age_max', 25));
    }

    public function test_batas_waktu_ai_lewat_menyembunyikan(): void
    {
        $vacancy = $this->vacancy();
        $this->analysis($vacancy, ['deadline' => '2026-12-10']);

        $this->get('/lowongan?tab=sembunyi')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.id', $vacancy->id)
            ->where('vacancies.0.hidden_reason', 'Batas waktu lewat')
            ->where('counts.sembunyi', 1));
    }

    public function test_urutan_memakai_batas_waktu_ai(): void
    {
        $later = $this->vacancy(['deadline' => $this->today->addDays(10)]);
        $fromAi = $this->vacancy();
        $this->analysis($fromAi, ['deadline' => '2026-12-13']);
        $open = $this->vacancy();

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.id', $fromAi->id)
            ->where('vacancies.1.id', $later->id)
            ->where('vacancies.2.id', $open->id));
    }

    public function test_tanda_penipuan_aturan_dan_ai(): void
    {
        $vacancy = $this->vacancy(['ad_text' => 'Peserta wajib membayar biaya pelatihan Rp1.500.000. Gaji Rp50.000.000 per bulan untuk lulusan SMA.']);
        $this->analysis($vacancy, ['scam' => [['flag' => 'Gaji tidak wajar', 'quote' => 'Gaji Rp50.000.000 per bulan untuk lulusan SMA.']]]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->where('vacancies.0.scam', [
            ['flag' => 'Diminta membayar biaya', 'quote' => 'Peserta wajib membayar biaya pelatihan Rp1.500.000.', 'source' => 'aturan'],
            ['flag' => 'Gaji tidak wajar', 'quote' => 'Gaji Rp50.000.000 per bulan untuk lulusan SMA.', 'source' => 'ai'],
        ]));
    }

    public function test_tanda_ai_dengan_kutipan_sama_tidak_dobel(): void
    {
        $vacancy = $this->vacancy(['ad_text' => 'Peserta wajib membayar biaya pelatihan Rp1.500.000.']);
        $this->analysis($vacancy, ['scam' => [['flag' => 'Biaya pelatihan dibebankan ke pelamar', 'quote' => 'peserta wajib membayar biaya pelatihan Rp1.500.000']]]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->has('vacancies.0.scam', 1)
            ->where('vacancies.0.scam.0.source', 'aturan'));
    }

    public function test_tanda_ai_yang_mengutip_peringatan_penipuan_dibuang(): void
    {
        $vacancy = $this->vacancy(['ad_text' => 'Waspada penipuan yang mengatasnamakan perusahaan dan meminta biaya administrasi.']);
        $this->analysis($vacancy, ['scam' => [['flag' => 'Diminta biaya administrasi', 'quote' => 'Waspada penipuan yang mengatasnamakan perusahaan dan meminta biaya administrasi.']]]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->where('vacancies.0.scam', []));
    }

    public function test_skor_dan_detail_analisis(): void
    {
        config(['services.openrouter.key' => '']);
        $vacancy = $this->vacancy(['ad_text' => 'Iklan']);
        $this->analysis($vacancy, [
            'company_fact' => 'PT Contoh membangun sistem koperasi',
            'sentence_id' => 'Kalimat ID.',
            'sentence_en' => 'English sentence.',
            'major' => ['verdict' => 'ya', 'quote' => 'S1 Informatika', 'reason' => 'Sesuai.'],
        ]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.score', ['role' => 'IT/AI', 'score' => 82])
            ->where('vacancies.0.analysis', ['status' => 'ok', 'error' => null]));

        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p
            ->where('vacancy.analysis.status', 'ok')
            ->where('vacancy.analysis.score_reason', 'Berpengalaman PHP.')
            ->where('vacancy.analysis.company_fact', 'PT Contoh membangun sistem koperasi')
            ->where('vacancy.analysis.sentence_id', 'Kalimat ID.')
            ->where('vacancy.analysis.sentence_en', 'English sentence.')
            ->where('vacancy.analysis.major_reason', 'Sesuai.')
            ->where('vacancy.analysis.model', 'google/gemini-2.5-flash-lite')
            ->where('vacancy.analysis.cost', 0.0002)
            ->where('analysing', false)
            ->where('ai', ['enabled' => false, 'key_present' => false]));
    }

    public function test_analisis_gagal_tampil(): void
    {
        $vacancy = $this->vacancy();
        $this->analysis($vacancy, status: 'gagal', error: 'Analisis gagal (HTTP 500).');

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.score', null)
            ->where('vacancies.0.ai_fields', [])
            ->where('vacancies.0.analysis', ['status' => 'gagal', 'error' => 'Analisis gagal (HTTP 500).']));
    }

    public function test_jurusan_ai_memindah_ke_tidak_memenuhi(): void
    {
        $this->withProfile();
        $vacancy = $this->vacancy(['facts' => ['majors' => 'S1 Teknik Elektro']]);
        $this->analysis($vacancy, ['major' => ['verdict' => 'tidak', 'quote' => 'S1 Teknik Elektro', 'reason' => 'Elektro.']]);

        $this->get('/lowongan?tab=tidak')->assertInertia(fn (Assert $p) => $p
            ->where('counts.tidak', 1)
            ->where('vacancies.0.id', $vacancy->id)
            ->where('vacancies.0.checks.0.result', 'tidak'));
    }

    public function test_detail_sedang_dianalisis(): void
    {
        $vacancy = $this->vacancy(['ad_text' => 'Iklan']);
        $run = VacancyRun::create(['kind' => 'analisis', 'status' => 'running']);

        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p->where('analysing', true));

        $run->forceFill(['created_at' => now()->subMinutes(31)])->save();
        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p->where('analysing', false));
    }

    public function test_tab_layak_urut_batas_waktu(): void
    {
        $this->withProfile();
        $later = $this->vacancy(['deadline' => $this->today->addDays(10)]);
        $soon = $this->vacancy(['deadline' => $this->today->addDays(3)]);
        $open = $this->vacancy();

        $this->get('/lowongan')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('tab', 'layak')
            ->where('profileReady', true)
            ->where('vacancies.0.id', $soon->id)
            ->where('vacancies.0.days_left', 3)
            ->where('vacancies.0.deadline', '2026-12-14')
            ->where('vacancies.1.id', $later->id)
            ->where('vacancies.2.id', $open->id)
            ->where('vacancies.2.days_left', null)
            ->where('counts', ['layak' => 3, 'tidak' => 0, 'sembunyi' => 0]));
    }

    public function test_tidak_memenuhi_pindah_tab(): void
    {
        $this->withProfile();
        $vacancy = $this->vacancy(['facts' => ['ipk_min' => 3.5]]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->has('vacancies', 0)->where('counts.tidak', 1));
        $this->get('/lowongan?tab=tidak')->assertInertia(fn (Assert $p) => $p
            ->where('tab', 'tidak')
            ->where('vacancies.0.id', $vacancy->id)
            ->where('vacancies.0.failed', true)
            ->where('vacancies.0.checks.0.key', 'ipk')
            ->where('vacancies.0.checks.0.result', 'tidak'));
    }

    public function test_batas_waktu_lewat_disembunyikan(): void
    {
        $vacancy = $this->vacancy(['deadline' => $this->today->subDay()]);

        $this->get('/lowongan?tab=sembunyi')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.id', $vacancy->id)
            ->where('vacancies.0.hidden_reason', 'Batas waktu lewat')
            ->where('counts.sembunyi', 1));
        $this->assertTrue(Vacancy::whereKey($vacancy->id)->exists());
    }

    public function test_sembunyikan_dan_tampilkan(): void
    {
        $vacancy = $this->vacancy();

        $this->post("/lowongan/{$vacancy->id}/sembunyikan", ['reason' => 'Tidak tertarik'])->assertRedirect();
        $this->get('/lowongan?tab=sembunyi')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.hidden_reason', 'Tidak tertarik'));
        $this->assertNotNull($vacancy->fresh()->hidden_at);

        $this->post("/lowongan/{$vacancy->id}/tampilkan")->assertRedirect();
        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->where('vacancies.0.id', $vacancy->id));
        $this->assertNull($vacancy->fresh()->hidden_reason);
        $this->assertSame(1, Vacancy::count());

        $this->post("/lowongan/{$vacancy->id}/sembunyikan", ['reason' => ''])->assertSessionHasErrors('reason');
    }

    public function test_perbaiki_perusahaan_dan_posisi(): void
    {
        $vacancy = $this->vacancy();

        $this->put("/lowongan/{$vacancy->id}", ['company' => 'PT Benar', 'position' => 'Backend Developer'])->assertRedirect();
        $this->assertSame(['PT Benar', 'Backend Developer'], [$vacancy->fresh()->company, $vacancy->fresh()->position]);

        $this->put("/lowongan/{$vacancy->id}", ['company' => '', 'position' => 'Backend Developer'])->assertSessionHasErrors('company');
    }

    public function test_tanpa_profil(): void
    {
        $this->vacancy(['facts' => ['ipk_min' => 3.5]]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('profileReady', false)
            ->where('vacancies.0.checks', [])
            ->where('vacancies.0.failed', false));
    }

    public function test_detail_lowongan(): void
    {
        $this->withProfile();
        $vacancy = $this->vacancy(['ad_text' => "Kualifikasi\nIPK min. 3,00", 'snippet' => 'Cuplikan', 'facts' => ['ipk_min' => 3.0, 'bond' => 'Ikatan dinas 2 tahun']]);

        $this->get("/lowongan/{$vacancy->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('vacancy.id', $vacancy->id)
            ->where('vacancy.ad_text', "Kualifikasi\nIPK min. 3,00")
            ->where('vacancy.snippet', 'Cuplikan')
            ->where('vacancy.bond', 'Ikatan dinas 2 tahun')
            ->where('vacancy.checks.0.result', 'memenuhi'));
        $this->get('/lowongan/abc')->assertNotFound();
    }

    public function test_cek_pantauan_memulai_proses(): void
    {
        $this->post('/lowongan/cek-pantauan')->assertRedirect()->assertSessionHas('flash.success', 'Pengecekan dimulai.');
        Queue::assertPushed(CheckWatchedPages::class, 1);

        $this->post('/lowongan/cek-pantauan')->assertRedirect()->assertSessionHas('flash.error', 'Proses masih berjalan.');
        Queue::assertPushed(CheckWatchedPages::class, 1);
    }

    public function test_cari_ai_butuh_mode_dan_kunci(): void
    {
        config(['services.openrouter.key' => '']);
        $this->post('/lowongan/cari-ai')->assertSessionHas('flash.error', 'Mode AI belum dinyalakan di Pengaturan.');

        AiSettings::save(['enabled' => true]);
        $this->post('/lowongan/cari-ai')->assertSessionHas('flash.error', 'API key OpenRouter belum diisi di web/.env.');
        Queue::assertNothingPushed();

        config(['services.openrouter.key' => 'test-key']);
        $this->post('/lowongan/cari-ai')->assertSessionHas('flash.success', 'Pencarian AI dimulai.');
        Queue::assertPushed(SearchWithAi::class, 1);
    }

    public function test_proses_antre_lama_ditandai_macet(): void
    {
        $run = VacancyRun::create(['kind' => 'pantauan', 'status' => 'queued']);
        $run->forceFill(['created_at' => now()->subSeconds(61)])->save();

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('runs.pantauan.id', $run->id)
            ->where('runs.pantauan.stuck', true)
            ->where('runs.ai', null));

        $run->forceFill(['created_at' => now()->subSeconds(10)])->save();
        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->where('runs.pantauan.stuck', false));
    }

    public function test_proses_mati_lebih_30_menit_tampil_terhenti(): void
    {
        // Worker dibunuh di tengah jalan: status tetap "running". Halaman harus melepaskan tombol, bukan berputar selamanya.
        $run = VacancyRun::create(['kind' => 'pantauan', 'status' => 'running']);
        $run->forceFill(['created_at' => now()->subMinutes(31)])->save();

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('runs.pantauan.status', 'failed')
            ->where('runs.pantauan.message', 'Terhenti (lebih dari 30 menit tanpa selesai).')
            ->where('runs.pantauan.stuck', false));
    }

    public function test_antre_di_belakang_proses_lain_bukan_macet(): void
    {
        // Satu worker mengerjakan satu proses; AI yang menunggu giliran tidak boleh menyuruh menyalakan worker.
        VacancyRun::create(['kind' => 'pantauan', 'status' => 'running']);
        $ai = VacancyRun::create(['kind' => 'ai', 'status' => 'queued']);
        $ai->forceFill(['created_at' => now()->subSeconds(120)])->save();

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p->where('runs.ai.stuck', false));
    }

    public function test_perkiraan_biaya_dan_status_ai(): void
    {
        config(['services.openrouter.key' => 'test-key']);
        AiSettings::save(['enabled' => true, 'engine' => 'parallel', 'per_run' => 10]);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('ai', ['enabled' => true, 'key_present' => true, 'estimate' => '±US$0,01'])
            ->where('cost', ['today' => 0, 'month' => 0]));
    }

    public function test_lamaran_tertaut_tampil(): void
    {
        $vacancy = $this->vacancy();
        $application = Application::open(['company' => $vacancy->company, 'position' => $vacancy->position, 'vacancy_id' => $vacancy->id], ApplicationStatus::Applied, $this->today);

        $this->get('/lowongan')->assertInertia(fn (Assert $p) => $p
            ->where('vacancies.0.application', ['id' => $application->id, 'status' => 'dilamar', 'status_label' => 'Dilamar']));
    }

    public function test_sedang_dianalisis_hanya_untuk_lowongan_yang_diproses(): void
    {
        $vacancy = $this->vacancy(['ad_text' => 'Iklan']);
        $other = $this->vacancy(['ad_text' => 'Iklan']);
        $run = VacancyRun::create(['kind' => 'analisis', 'status' => 'running', 'summary' => ['vacancy_id' => $other->id]]);

        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p->where('analysing', false));
        $this->get("/lowongan/{$other->id}")->assertInertia(fn (Assert $p) => $p->where('analysing', true));

        $run->update(['summary' => null]);
        $this->analysis($vacancy);
        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p->where('analysing', false));
        $this->get("/lowongan/{$other->id}")->assertInertia(fn (Assert $p) => $p->where('analysing', true));
    }

    public function test_tanggal_analisis_memakai_wib(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 02:00', 'Asia/Jakarta'));
        $vacancy = $this->vacancy(['ad_text' => 'Iklan']);
        $this->analysis($vacancy);

        $this->get("/lowongan/{$vacancy->id}")->assertInertia(fn (Assert $p) => $p->where('vacancy.analysis.created_at', '2026-12-11'));
    }
}
