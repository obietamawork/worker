<?php

namespace Tests\Feature\Applications;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LetterRecordingTest extends TestCase
{
    use RefreshDatabase;

    private function download(array $extra = []): TestResponse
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

    public function test_unduh_surat_membuat_lamaran_disiapkan(): void
    {
        $this->download()->assertOk()->assertHeader('content-type', 'application/pdf');

        $app = Application::sole();
        $this->assertSame(ApplicationStatus::Prepared, $app->status);
        $this->assertSame(['Isi surat', 'Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf', 'id', 'situs karier'], [$app->letter_text, $app->letter_filename, $app->letter_format, $app->source]);
        $this->assertCount(1, $app->events);
    }

    public function test_unduh_ulang_memperbarui_lamaran_yang_sama(): void
    {
        $this->download();
        $this->download(['company' => 'pt  maju jaya', 'text' => 'Isi surat versi 2']);

        $this->assertSame(1, Application::count());
        $this->assertSame('Isi surat versi 2', Application::sole()->letter_text);
    }

    public function test_lamaran_yang_sudah_selesai_tidak_ditimpa(): void
    {
        $old = Application::open(['company' => 'PT Maju Jaya', 'position' => 'Backend Developer', 'letter_text' => 'Lama'], ApplicationStatus::Rejected, CarbonImmutable::parse('2026-11-01'));

        $this->download();

        $this->assertSame(2, Application::count());
        $this->assertSame('Lama', $old->fresh()->letter_text);
    }

    public function test_gagal_mencatat_tidak_menggagalkan_unduhan(): void
    {
        // Database sedang tidak bisa ditulisi (mis. terkunci oleh unduhan lain): PDF tetap harus terunduh.
        Schema::drop('application_events');
        Schema::drop('applications');

        $response = $this->download()->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_unduh_tanpa_data_perusahaan_tidak_mencatat(): void
    {
        $this->post('/cover-letter/pdf', ['text' => 'Isi', 'filename' => 'Surat_Lamaran_A_B.pdf'])->assertOk();

        $this->assertSame(0, Application::count());
    }
}
