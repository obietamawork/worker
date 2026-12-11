<?php

namespace Tests\Feature\Vacancies;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Profile\ProfileImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class QuickActionTest extends TestCase
{
    use ReadsProfileFixtures, RefreshDatabase;

    private const AD_ID = "Kualifikasi:\n- S1 Teknik Informatika\n- Pengalaman dengan Laravel dan PHP\nKami mencari backend developer yang teliti.";

    private const AD_EN = "Requirements:\n- Bachelor in Computer Science\n- Experience with Laravel\nQualifications: you will build APIs. We are a growing team.";

    protected function setUp(): void
    {
        parent::setUp();
        ProfileSnapshot::create(['data' => app(ProfileImporter::class)->read($this->fixtureDir())->toArray(), 'imported_at' => now()]);
    }

    /** @param array<string, mixed> $attributes */
    private function vacancy(array $attributes = []): Vacancy
    {
        return Vacancy::create(array_merge([
            'url' => 'https://career.contoh.test/jobs/1',
            'domain' => 'career.contoh.test',
            'source' => 'pantauan',
            'company' => 'PT Contoh Maju',
            'position' => 'Backend Developer',
            'ad_text' => self::AD_ID,
            'read_status' => 'ok',
        ], $attributes));
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('lamaran.timezone'))->startOfDay();
    }

    public function test_surat_tanpa_peringatan_langsung_pdf(): void
    {
        $vacancy = $this->vacancy();

        $response = $this->post("/lowongan/{$vacancy->id}/surat");

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('attachment; filename="', $response->headers->get('Content-Disposition'));
        $application = Application::sole();
        $this->assertSame(ApplicationStatus::Prepared, $application->status);
        $this->assertSame($vacancy->id, $application->vacancy_id);
        $this->assertSame('https://career.contoh.test/jobs/1', $application->job_url);
        $this->assertSame('id', $application->letter_format);
        $this->assertStringContainsString('PT Contoh Maju', $application->letter_text);
    }

    /** @param array<string, mixed> $result */
    private function analysed(Vacancy $vacancy, array $result): void
    {
        VacancyAnalysis::create(['vacancy_id' => $vacancy->id, 'status' => 'ok', 'model' => 'm/x', 'cost' => 0.0002, 'result' => $result]);
    }

    public function test_surat_dengan_kalimat_ai_membuka_form(): void
    {
        $vacancy = $this->vacancy();
        $this->analysed($vacancy, ['company_fact' => 'PT Contoh Maju melayani 200 koperasi', 'sentence_id' => 'Pengalaman saya membangun aplikasi absensi cocok dengan layanan koperasi PT Contoh Maju.', 'sentence_en' => 'My attendance app fits.']);

        $response = $this->postJson("/lowongan/{$vacancy->id}/surat");

        $response->assertOk()
            ->assertJsonPath('open', '/cover-letter?lowongan='.$vacancy->id)
            ->assertJsonPath('reason', 'Kalimat perusahaan dari AI sudah diisi. Periksa dulu, lalu unduh.');
        $this->assertSame(0, Application::count());
    }

    public function test_surat_tanpa_kalimat_ai_tetap_langsung_pdf(): void
    {
        $vacancy = $this->vacancy();
        $this->analysed($vacancy, ['company_fact' => null, 'sentence_id' => null, 'sentence_en' => null]);
        VacancyAnalysis::create(['vacancy_id' => $this->vacancy(['url' => 'https://career.contoh.test/jobs/2'])->id, 'status' => 'gagal', 'model' => 'm/x', 'cost' => 0.0, 'result' => null]);

        $this->post("/lowongan/{$vacancy->id}/surat")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_surat_dengan_peringatan_buka_form(): void
    {
        $vacancy = $this->vacancy(['position' => 'Backend Developer ★']);

        $response = $this->postJson("/lowongan/{$vacancy->id}/surat");

        $response->assertOk()->assertJsonPath('open', '/cover-letter?lowongan='.$vacancy->id);
        $this->assertStringStartsWith('Surat punya peringatan: Karakter berikut', $response->json('reason'));
        $this->assertSame(0, Application::count());
    }

    public function test_surat_tanpa_perusahaan_buka_form(): void
    {
        $vacancy = $this->vacancy(['company' => null]);

        $this->postJson("/lowongan/{$vacancy->id}/surat")->assertOk()->assertExactJson([
            'open' => '/cover-letter?lowongan='.$vacancy->id,
            'reason' => 'Perusahaan atau posisi belum terbaca.',
        ]);
    }

    public function test_surat_tanpa_profil_buka_form(): void
    {
        ProfileSnapshot::query()->delete();
        $vacancy = $this->vacancy();

        $this->postJson("/lowongan/{$vacancy->id}/surat")->assertOk()->assertExactJson([
            'open' => '/cover-letter?lowongan='.$vacancy->id,
            'reason' => 'Impor profil dulu di Pengaturan.',
        ]);
    }

    public function test_iklan_inggris_format_en(): void
    {
        $vacancy = $this->vacancy(['ad_text' => self::AD_EN]);

        $this->post("/lowongan/{$vacancy->id}/surat")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $application = Application::sole();
        $this->assertSame('en', $application->letter_format);
        $this->assertStringContainsString('Dear', $application->letter_text);
    }

    public function test_dilamar_membuat_lamaran(): void
    {
        $vacancy = $this->vacancy();

        $this->post("/lowongan/{$vacancy->id}/dilamar")->assertRedirect()->assertSessionHas('flash.success', 'Ditandai Dilamar.');

        $application = Application::sole();
        $this->assertSame(ApplicationStatus::Applied, $application->status);
        $this->assertSame($vacancy->id, $application->vacancy_id);
        $this->assertSame('career.contoh.test', $application->source);
        $this->assertSame($this->today()->toDateString(), $application->applied_on->toDateString());
        $this->assertSame(2, $application->events()->count());
    }

    public function test_dilamar_memakai_lamaran_yang_ada(): void
    {
        $existing = Application::open(['company' => 'pt contoh maju', 'position' => 'BACKEND DEVELOPER'], ApplicationStatus::Prepared, $this->today());
        $vacancy = $this->vacancy();

        $this->post("/lowongan/{$vacancy->id}/dilamar")->assertRedirect();

        $this->assertSame(1, Application::count());
        $existing->refresh();
        $this->assertSame($vacancy->id, $existing->vacancy_id);
        $this->assertSame(ApplicationStatus::Applied, $existing->status);
    }

    public function test_dilamar_tidak_memundurkan_status(): void
    {
        $vacancy = $this->vacancy();
        $existing = Application::open(['company' => 'PT Contoh Maju', 'position' => 'Backend Developer', 'vacancy_id' => $vacancy->id], ApplicationStatus::Interview, $this->today());

        $this->post("/lowongan/{$vacancy->id}/dilamar")->assertRedirect();

        $this->assertSame(ApplicationStatus::Interview, $existing->fresh()->status);
        $this->assertSame(1, $existing->events()->count());
    }

    public function test_dilamar_tanpa_posisi_ditolak(): void
    {
        $vacancy = $this->vacancy(['position' => null]);

        $this->post("/lowongan/{$vacancy->id}/dilamar")->assertRedirect()->assertSessionHas('flash.error', 'Perusahaan atau posisi belum terbaca.');

        $this->assertSame(0, Application::count());
    }
}
