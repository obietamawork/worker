<?php

namespace Tests\Feature\Vacancies;

use App\Ai\AiStopException;
use App\Models\AiCall;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Models\VacancyRun;
use App\Profile\ProfileImporter;
use App\Settings\AiSettings;
use App\Vacancies\Analysis\ProfileDigest;
use App\Vacancies\Analysis\VacancyAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\Support\FakeOpenRouterChat;
use Tests\Support\FakeOpenRouterSearch;
use Tests\TestCase;

class VacancyAnalyzerTest extends TestCase
{
    use ReadsProfileFixtures, RefreshDatabase;

    public const AD = "PT Contoh membangun sistem pembayaran untuk 200 koperasi di Jawa Tengah.\n"
        ."Lokasi: Semarang\nGaji Rp5.000.000 per bulan\nKualifikasi: S1 Teknik Elektro, IPK minimal 3,00.\n"
        .'Lamaran ditutup 20 Desember 2026.';

    private Vacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.openrouter.key' => 'test-key']);
        ProfileSnapshot::create(['data' => app(ProfileImporter::class)->read($this->fixtureDir())->toArray(), 'imported_at' => now()]);
        $this->vacancy = self::makeVacancy();
    }

    public static function makeVacancy(array $attributes = []): Vacancy
    {
        static $n = 0;
        $n++;

        return Vacancy::create(array_merge([
            'url' => "https://career.contoh.test/jobs/{$n}",
            'domain' => 'career.contoh.test',
            'source' => 'pantauan',
            'company' => 'PT Contoh',
            'position' => 'Programmer',
            'ad_text' => self::AD,
            'read_status' => 'ok',
        ], $attributes));
    }

    /** @return array<string, mixed> */
    public static function answer(array $overrides = []): array
    {
        return array_merge([
            'lokasi' => 'Semarang', 'gaji' => 'Gaji Rp5.000.000 per bulan',
            'batas_waktu' => '2026-12-20', 'batas_waktu_kutipan' => 'Lamaran ditutup 20 Desember 2026',
            'ipk_min' => 3.0, 'usia_maks' => null, 'pengalaman_min_tahun' => null, 'lulus_dari' => null, 'lulus_sampai' => null,
            'jurusan_diminta' => 'S1 Teknik Elektro', 'jurusan_cocok' => 'tidak', 'jurusan_alasan' => 'Iklan meminta Teknik Elektro.',
            'tanda_penipuan' => [], 'kategori_peran' => 'IT/AI', 'skor' => 40, 'alasan_skor' => 'Berpengalaman PHP.',
            'fakta_perusahaan' => 'PT Contoh membangun sistem pembayaran untuk 200 koperasi',
            'kalimat_id' => 'Pengalaman saya membangun aplikasi absensi PHP sejalan dengan sistem pembayaran PT Contoh.',
            'kalimat_en' => 'My PHP attendance app experience fits the payment system PT Contoh builds.',
        ], $overrides);
    }

    private function analyze(?int $runId = null): VacancyAnalysis
    {
        $digest = app(ProfileDigest::class)->from(ProfileSnapshot::current());

        return app(VacancyAnalyzer::class)->analyze($this->vacancy, $digest, AiSettings::load(), $runId);
    }

    public function test_hasil_tervalidasi_disimpan_dan_biaya_dicatat(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::reply(self::answer(['lokasi' => 'Kota Semarang']), 0.00025)]);
        $run = VacancyRun::create(['kind' => 'analisis', 'status' => 'running']);

        $analysis = $this->analyze($run->id);

        $this->assertSame('ok', $analysis->status);
        $this->assertSame('google/gemini-2.5-flash-lite', $analysis->model);
        $this->assertSame(0.00025, $analysis->cost);
        $this->assertNull($analysis->result['location'], 'Lokasi parafrasa harus dibuang.');
        $this->assertSame('2026-12-20', $analysis->result['deadline']);
        $this->assertSame('tidak', $analysis->result['major']['verdict']);

        $call = AiCall::sole();
        $this->assertSame(AiCall::ANALYSIS_ENGINE, $call->engine);
        $this->assertSame($run->id, $call->vacancy_run_id);
        $this->assertSame("#{$this->vacancy->id} PT Contoh · Programmer", $call->query);
        $this->assertSame(0.00025, $call->cost);
        $this->assertSame('ok', $call->status);
    }

    public function test_permintaan_tanpa_data_pribadi(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::reply(self::answer())]);

        $this->analyze();

        Http::assertSent(function (Request $request) {
            $body = FakeOpenRouterSearch::sent($request);
            $sent = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach (['Budi Contoh', 'budi.contoh@example.com', '800-0000-0000', 'Jl. Contoh', '5 Maret 2002', 'github.com/budicontoh'] as $private) {
                if (str_contains($sent, $private)) {
                    return false;
                }
            }
            $user = $body['messages'][1]['content'];

            return $body['model'] === 'google/gemini-2.5-flash-lite'
                && str_contains($user, "PROFIL PELAMAR:\nProgram studi: Teknik Informatika")
                && str_contains($user, "IKLAN (PT Contoh · Programmer):\nPT Contoh membangun")
                && str_contains($user, 'Gaji Rp5.000.000 per bulan')
                && stripos($body['messages'][0]['content'], 'persis') !== false
                && str_contains($body['messages'][0]['content'], 'bukan tugas atau syarat posisi')
                && str_contains($body['messages'][0]['content'], 'Keahlian, bahasa pemrograman, atau alat bukan jurusan')
                && str_contains($body['messages'][0]['content'], 'paling banyak 30 kata')
                && $body['response_format']['json_schema']['name'] === 'analisis_lowongan';
        });
    }

    public function test_iklan_panjang_dipotong(): void
    {
        $this->vacancy->update(['ad_text' => self::AD."\n".str_repeat('x', 20000)]);
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::reply(self::answer())]);

        $this->analyze();

        Http::assertSent(fn (Request $request) => mb_strlen(FakeOpenRouterSearch::sent($request)['messages'][1]['content']) < VacancyAnalyzer::AD_MAX + 5000);
    }

    public function test_analisis_ulang_menimpa(): void
    {
        Http::fake(['openrouter.ai/*' => Http::sequence()
            ->push(FakeOpenRouterChat::body(json_encode(self::answer(['skor' => 40]))))
            ->push(FakeOpenRouterChat::body(json_encode(self::answer(['skor' => 75])))),
        ]);

        $this->analyze();
        $this->analyze();

        $this->assertSame(75, VacancyAnalysis::sole()->result['score']);
        $this->assertSame(2, AiCall::count());
    }

    public function test_galat_dicatat_gagal(): void
    {
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(500)]);

        $analysis = $this->analyze();

        $this->assertSame('gagal', $analysis->status);
        $this->assertSame('Analisis gagal (HTTP 500).', $analysis->error);
        $this->assertNull($analysis->result);
        $this->assertSame('gagal', AiCall::sole()->status);
    }

    public function test_kunci_ditolak_dilempar_tanpa_mengubah_analisis(): void
    {
        VacancyAnalysis::create(['vacancy_id' => $this->vacancy->id, 'status' => 'ok', 'model' => 'm/x', 'cost' => 0.0002, 'result' => ['score' => 50]]);
        Http::fake(['openrouter.ai/*' => FakeOpenRouterSearch::error(401)]);

        try {
            $this->analyze();
            $this->fail('Seharusnya berhenti.');
        } catch (AiStopException) {
        }

        $this->assertSame(['ok', 50], [VacancyAnalysis::sole()->status, VacancyAnalysis::sole()->result['score']]);
        $this->assertSame('gagal', AiCall::sole()->status);
    }

    public function test_batas_waktu_tanpa_tahun_memakai_tanggal_iklan(): void
    {
        $this->vacancy->update(['ad_text' => "Lowongan Programmer PT Contoh.\nLamaran paling lambat 20 Desember.", 'posted_on' => '2026-11-25']);
        Http::fake(['openrouter.ai/*' => FakeOpenRouterChat::reply(self::answer(['batas_waktu' => '2024-12-20', 'batas_waktu_kutipan' => 'paling lambat 20 Desember']))]);

        $this->assertSame('2026-12-20', $this->analyze()->result['deadline']);
    }
}
