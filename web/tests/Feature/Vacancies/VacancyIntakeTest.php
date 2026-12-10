<?php

namespace Tests\Feature\Vacancies;

use App\Models\Vacancy;
use App\Settings\AiSettings;
use App\Vacancies\IntakeOutcome;
use App\Vacancies\Reading\PageReader;
use App\Vacancies\Reading\VacancyFacts;
use App\Vacancies\VacancyIntake;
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
}
