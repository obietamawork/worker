<?php

namespace Tests\Feature\Applications;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use App\Models\Vacancy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Menyalin versi teks di form cover letter mencatat lamaran, terpisah dari surat PDF (rancangan opsi B 5.5).
 */
class TextLetterRecordingTest extends TestCase
{
    use RefreshDatabase;

    private function copy(array $extra = []): TestResponse
    {
        return $this->postJson('/cover-letter/teks', [
            'text' => 'Teks kolom isian',
            'company' => 'PT Maju Jaya',
            'position' => 'Backend Developer',
            'format' => 'id',
            'source' => 'situs karier',
            ...$extra,
        ]);
    }

    private function downloadPdf(array $extra = []): TestResponse
    {
        return $this->post('/cover-letter/pdf', [
            'text' => 'Isi surat',
            'filename' => 'Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf',
            'company' => 'PT Maju Jaya',
            'position' => 'Backend Developer',
            'format' => 'id',
            'source' => 'situs karier',
            ...$extra,
        ]);
    }

    private function vacancy(): Vacancy
    {
        return Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'pantauan',
            'company' => 'PT Maju Jaya', 'position' => 'Backend Developer - Semarang', 'read_status' => 'ok',
        ]);
    }

    public function test_surat_dari_form_lowongan_tertaut(): void
    {
        // Rancangan 5.8: lamaran dari aksi lowongan tertaut otomatis, walau posisinya diubah di form.
        $vacancy = $this->vacancy();

        $this->downloadPdf(['vacancy_id' => $vacancy->id])->assertOk();

        $application = Application::sole();
        $this->assertSame($vacancy->id, $application->vacancy_id);
        $this->assertSame('https://career.contoh.test/jobs/1', $application->job_url);
    }

    public function test_teks_dari_form_lowongan_tertaut(): void
    {
        $vacancy = $this->vacancy();

        $this->copy(['vacancy_id' => $vacancy->id])->assertOk();

        $this->assertSame($vacancy->id, Application::sole()->vacancy_id);
    }

    public function test_lowongan_tidak_dikenal_ditolak(): void
    {
        $this->copy(['vacancy_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('vacancy_id');
        $this->assertSame(0, Application::count());
    }

    public function test_salin_teks_membuat_lamaran_disiapkan(): void
    {
        $response = $this->copy()->assertOk();

        $app = Application::sole();
        $response->assertJsonPath('application_id', $app->id);
        $this->assertSame(ApplicationStatus::Prepared, $app->status);
        $this->assertSame(['Teks kolom isian', 'id', 'situs karier'], [$app->plain_letter_text, $app->plain_letter_format, $app->source]);
        $this->assertNotNull($app->plain_letter_saved_at);
        $this->assertNull($app->letter_text);
        $this->assertCount(1, $app->events);
    }

    public function test_salin_dua_kali_tetap_satu_lamaran_dengan_teks_terbaru(): void
    {
        $this->copy();
        $this->copy(['company' => 'pt  maju jaya', 'text' => 'Teks versi 2']);

        $this->assertSame(1, Application::count());
        $this->assertSame('Teks versi 2', Application::sole()->plain_letter_text);
    }

    public function test_unduh_pdf_dan_salin_teks_tersimpan_keduanya(): void
    {
        $this->downloadPdf()->assertOk();
        $this->copy()->assertOk();

        $app = Application::sole();
        $this->assertSame(['Isi surat', 'Teks kolom isian'], [$app->letter_text, $app->plain_letter_text]);

        $this->downloadPdf(['text' => 'Isi surat 2'])->assertOk();

        $app->refresh();
        $this->assertSame(['Isi surat 2', 'Teks kolom isian'], [$app->letter_text, $app->plain_letter_text]);
    }

    public function test_salin_teks_tidak_menimpa_lamaran_yang_sudah_selesai(): void
    {
        $old = Application::open(['company' => 'PT Maju Jaya', 'position' => 'Backend Developer'], ApplicationStatus::Rejected, CarbonImmutable::parse('2026-11-01'));

        $this->copy()->assertOk();

        $this->assertSame(2, Application::count());
        $this->assertNull($old->fresh()->plain_letter_text);
    }

    public function test_salin_teks_menolak_isian_tidak_valid(): void
    {
        $this->copy(['company' => null])->assertUnprocessable()->assertJsonValidationErrors('company');
        $this->copy(['text' => str_repeat('a', 10001)])->assertUnprocessable()->assertJsonValidationErrors('text');

        $this->assertSame(0, Application::count());
    }

    public function test_gagal_mencatat_teks_mengembalikan_galat(): void
    {
        Schema::drop('application_events');
        Schema::drop('applications');

        $this->copy()->assertStatus(500);
    }
}
