<?php

namespace Tests\Feature\Vacancies;

use App\Models\Vacancy;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use App\Vacancies\IntakeOutcome;
use App\Vacancies\Reading\PageReader;
use App\Vacancies\Reading\VacancyFacts;
use App\Vacancies\VacancyIntake;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesJobPages;
use Tests\TestCase;

class VacancyIntakeTest extends TestCase
{
    use FakesJobPages, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function intake(): VacancyIntake
    {
        return new VacancyIntake($this->quickFetcher(), new PageReader, new VacancyFacts);
    }

    private function skipReason(string $url): ?string
    {
        return DB::table('skipped_urls')->where('url', $url)->value('reason');
    }

    public function test_lowongan_baru_tersimpan_dengan_fakta(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => $this->htmlResponse($this->jobPage()),
        ]);

        $outcome = $this->intake()->take('https://career.contoh.test/jobs/1', 'ai', AiSettings::DEFAULT_BLOCKED, 'Junior SE - PT Contoh', 'Cuplikan hasil cari');

        $this->assertSame(IntakeOutcome::New, $outcome);
        $vacancy = Vacancy::sole();
        $this->assertSame('PT Contoh Maju', $vacancy->company);
        $this->assertSame('Junior Software Engineer', $vacancy->position);
        $this->assertSame('2026-12-31', $vacancy->deadline->toDateString());
        $this->assertSame(3.0, $vacancy->facts['ipk_min']);
        $this->assertSame('ai', $vacancy->source);
        $this->assertSame('ok', $vacancy->read_status);
        $this->assertSame('career.contoh.test', $vacancy->domain);
        $this->assertSame('Cuplikan hasil cari', $vacancy->snippet);
    }

    public function test_url_sama_tidak_diambil_ulang(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => $this->htmlResponse($this->jobPage()),
        ]);
        $intake = $this->intake();
        $intake->take('https://career.contoh.test/jobs/1', 'ai', AiSettings::DEFAULT_BLOCKED);
        Http::assertSentCount(2);

        $outcome = $this->intake()->take('https://career.contoh.test/jobs/1?utm_source=google', 'ai', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(IntakeOutcome::Known, $outcome);
        Http::assertSentCount(2);
    }

    public function test_url_terblokir_dicatat_dilewati(): void
    {
        Http::fake();

        $this->assertSame(IntakeOutcome::Skipped, $this->intake()->take('https://glints.com/id/x', 'ai', AiSettings::DEFAULT_BLOCKED));
        $this->assertSame('diblokir', $this->skipReason('https://glints.com/id/x'));
        Http::assertNothingSent();

        $this->assertSame(IntakeOutcome::Known, $this->intake()->take('https://glints.com/id/x', 'ai', AiSettings::DEFAULT_BLOCKED));
    }

    public function test_halaman_daftar_dilewati(): void
    {
        Http::fake();

        $outcome = $this->intake()->take('https://id.example.test/q-programmer-jobs.html', 'ai', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(IntakeOutcome::Skipped, $outcome);
        $this->assertSame('bukan halaman lowongan', $this->skipReason('https://id.example.test/q-programmer-jobs.html'));
        Http::assertNothingSent();
    }

    public function test_gagal_dibaca_tetap_disimpan(): void
    {
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => Http::response('Forbidden', 403),
        ]);

        $outcome = $this->intake()->take('https://career.contoh.test/jobs/9', 'ai', AiSettings::DEFAULT_BLOCKED, 'Programmer - PT Ditolak', 'Dicari programmer');

        $this->assertSame(IntakeOutcome::Failed, $outcome);
        $vacancy = Vacancy::sole();
        $this->assertSame('gagal', $vacancy->read_status);
        $this->assertSame('Situs menjawab HTTP 403.', $vacancy->read_error);
        $this->assertSame('Dicari programmer', $vacancy->snippet);
        $this->assertSame('Programmer - PT Ditolak', $vacancy->position);
        $this->assertSame('Programmer - PT Ditolak', $vacancy->title);
    }

    public function test_duplikat_perusahaan_dan_posisi(): void
    {
        $existing = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'ai',
            'company' => 'PT Contoh Maju', 'position' => 'Junior Software Engineer', 'read_status' => 'ok',
        ]);
        Http::fake([
            'jobs.lain.test/robots.txt' => Http::response('', 404),
            'jobs.lain.test/*' => $this->htmlResponse($this->jobPage([
                'title' => 'junior software engineer',
                'hiringOrganization' => ['name' => 'pt contoh maju '],
            ])),
        ]);

        $outcome = $this->intake()->take('https://jobs.lain.test/lowongan/77', 'ai', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(IntakeOutcome::Skipped, $outcome);
        $this->assertSame('duplikat dari #'.$existing->id, $this->skipReason('https://jobs.lain.test/lowongan/77'));
        $this->assertSame(1, Vacancy::count());
    }

    public function test_halaman_latin1_dengan_meta_charset_terbaca_utuh(): void
    {
        // Halaman lama: charset di header DAN di <meta>. Setelah diubah ke UTF-8, isinya tidak boleh rusak ("CafÃ©").
        $html = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1"><title>x</title></head>'
            .'<body><h1>Barista Café</h1><p>Kualifikasi: pengalaman di café – minimal 1 tahun</p></body></html>';
        Http::fake([
            'kopi.contoh.test/robots.txt' => Http::response('', 404),
            'kopi.contoh.test/*' => Http::response(mb_convert_encoding($html, 'ISO-8859-1', 'UTF-8'), 200, ['Content-Type' => 'text/html; charset=iso-8859-1']),
        ]);

        $this->intake()->take('https://kopi.contoh.test/lowongan/1', 'ai', AiSettings::DEFAULT_BLOCKED);

        $vacancy = Vacancy::sole();
        $this->assertSame('Barista Café', $vacancy->position);
        $this->assertStringContainsString('pengalaman di café', $vacancy->ad_text);
    }

    public function test_lowongan_lama_lewat_batas_waktu_bukan_duplikat(): void
    {
        // Perusahaan membuka ulang posisi yang sama: yang lama sudah lewat batas waktu (otomatis disembunyikan), yang baru harus masuk.
        Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'ai',
            'company' => 'PT Contoh Maju', 'position' => 'Management Trainee', 'read_status' => 'ok',
            'deadline' => CarbonImmutable::now('Asia/Jakarta')->subDays(3),
        ]);
        Http::fake([
            'career.contoh.test/robots.txt' => Http::response('', 404),
            'career.contoh.test/*' => $this->htmlResponse($this->jobPage([
                'title' => 'Management Trainee',
                'hiringOrganization' => ['name' => 'PT Contoh Maju'],
            ])),
        ]);

        $outcome = $this->intake()->take('https://career.contoh.test/jobs/2', 'ai', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(IntakeOutcome::New, $outcome);
        $this->assertSame(2, Vacancy::count());
    }

    public function test_posisi_berisi_nama_perusahaan_bukan_duplikat(): void
    {
        // Judul yang hanya nama situs tidak membedakan lowongan, jadi tidak dipakai untuk mencari duplikat.
        Vacancy::create([
            'url' => 'https://karier.contoh.test/jobs/1/show', 'domain' => 'karier.contoh.test', 'source' => 'pantauan',
            'company' => 'Contoh Karier', 'position' => 'Contoh Karier', 'read_status' => 'ok',
        ]);
        Http::fake([
            'karier.contoh.test/robots.txt' => Http::response('', 404),
            'karier.contoh.test/*' => $this->htmlResponse('<html><head><meta property="og:site_name" content="Contoh Karier"></head>'
                .'<body><h1>Contoh Karier</h1><p>Programmer, IPK minimal 3,00</p></body></html>'),
        ]);

        $outcome = $this->intake()->take('https://karier.contoh.test/jobs/2/show', 'pantauan', AiSettings::DEFAULT_BLOCKED);

        $this->assertSame(IntakeOutcome::New, $outcome);
        $this->assertSame(2, Vacancy::count());
    }

    public function test_nama_perusahaan_pantauan_menggantikan_nama_situs(): void
    {
        // Tanpa data terstruktur, perusahaan hanya ditebak dari og:site_name ("Contoh Karier"); nama dari pemilik lebih tepat untuk surat.
        $page = WatchedPage::create(['url' => 'https://karier.contoh.test/jobs', 'company' => 'PT Contoh Maju', 'active' => true]);
        Http::fake([
            'karier.contoh.test/robots.txt' => Http::response('', 404),
            'karier.contoh.test/*' => $this->htmlResponse('<html><head><meta property="og:site_name" content="Contoh Karier"></head>'
                .'<body><h1>Programmer</h1><p>Kualifikasi</p></body></html>'),
        ]);

        $this->intake()->take('https://karier.contoh.test/jobs/2/show', 'pantauan', AiSettings::DEFAULT_BLOCKED, null, null, $page);

        $this->assertSame('PT Contoh Maju', Vacancy::sole()->company);
        $this->assertSame('Programmer', Vacancy::sole()->position);
    }

    public function test_judul_nama_situs_bukan_duplikat_walau_pantauan_bernama(): void
    {
        $page = WatchedPage::create(['url' => 'https://karier.contoh.test/jobs', 'company' => 'PT Contoh Maju', 'active' => true]);
        Vacancy::create([
            'url' => 'https://karier.contoh.test/jobs/1/show', 'domain' => 'karier.contoh.test', 'source' => 'pantauan',
            'company' => 'PT Contoh Maju', 'position' => 'Contoh Karier', 'read_status' => 'ok',
        ]);
        Http::fake([
            'karier.contoh.test/robots.txt' => Http::response('', 404),
            'karier.contoh.test/*' => $this->htmlResponse('<html><head><meta property="og:site_name" content="Contoh Karier"></head>'
                .'<body><h1>Contoh Karier</h1><p>Programmer</p></body></html>'),
        ]);

        $outcome = $this->intake()->take('https://karier.contoh.test/jobs/2/show', 'pantauan', AiSettings::DEFAULT_BLOCKED, null, null, $page);

        $this->assertSame(IntakeOutcome::New, $outcome);
    }

    public function test_data_terstruktur_tetap_dipakai_walau_pantauan_bernama(): void
    {
        $page = WatchedPage::create(['url' => 'https://karier.contoh.test/jobs', 'company' => 'Contoh', 'active' => true]);
        Http::fake([
            'karier.contoh.test/robots.txt' => Http::response('', 404),
            'karier.contoh.test/*' => $this->htmlResponse($this->jobPage(['hiringOrganization' => ['name' => 'PT Contoh Maju Bersama']])),
        ]);

        $this->intake()->take('https://karier.contoh.test/jobs/3/show', 'pantauan', AiSettings::DEFAULT_BLOCKED, null, null, $page);

        $this->assertSame('PT Contoh Maju Bersama', Vacancy::sole()->company);
    }
}
