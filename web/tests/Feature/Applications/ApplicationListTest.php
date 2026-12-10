<?php

namespace Tests\Feature\Applications;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApplicationListTest extends TestCase
{
    use RefreshDatabase;

    public function test_daftar_kosong(): void
    {
        $this->get('/lamaran')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Applications/Index')
            ->has('applications', 0)
            ->where('counts.semua', 0)
            ->where('counts.dilamar', 0));
    }

    public function test_tambah_lamaran_manual(): void
    {
        $response = $this->post('/lamaran', [
            'company' => 'PT Maju Jaya', 'position' => 'Backend Developer', 'status' => 'dilamar',
            'happened_on' => '2026-12-08', 'source' => 'JobStreet', 'job_url' => 'https://contoh.test/lowongan/1', 'notes' => 'Lewat Easy Apply',
        ]);

        $app = Application::sole();
        $response->assertRedirect("/lamaran/{$app->id}")->assertSessionHas('flash.success', 'Lamaran dicatat.');
        $this->assertSame('2026-12-08', $app->applied_on->toDateString());
        $this->assertSame('2026-12-08', $app->events[0]->happened_on->toDateString());
    }

    public function test_validasi_berbahasa_indonesia(): void
    {
        $this->post('/lamaran', ['status' => 'dilamar', 'happened_on' => '2026-12-08', 'job_url' => 'bukan url'])
            ->assertSessionHasErrors([
                'company' => 'Nama perusahaan wajib diisi.',
                'job_url' => 'Link lowongan harus berupa URL yang valid.',
            ]);
    }

    public function test_filter_status_dan_cari(): void
    {
        $on = CarbonImmutable::parse('2026-12-01');
        Application::open(['company' => 'PT Maju Jaya', 'position' => 'Backend'], ApplicationStatus::Applied, $on);
        Application::open(['company' => 'PT Lain', 'position' => 'Maju Sales'], ApplicationStatus::Interview, $on);
        Application::open(['company' => 'CV Tiga', 'position' => 'Admin'], ApplicationStatus::Applied, $on);

        $this->get('/lamaran?status=dilamar')->assertInertia(fn (Assert $p) => $p
            ->has('applications', 2)
            ->where('counts.semua', 3)
            ->where('counts.dilamar', 2)
            ->where('counts.wawancara', 1));
        $this->get('/lamaran?q=maju')->assertInertia(fn (Assert $p) => $p->has('applications', 2));
        $this->get('/lamaran?status=ngawur')->assertInertia(fn (Assert $p) => $p->has('applications', 3)->where('filters.status', null));
    }

    public function test_link_lowongan_hanya_http_atau_https(): void
    {
        $this->post('/lamaran', [
            'company' => 'PT A', 'position' => 'B', 'status' => 'dilamar', 'happened_on' => '2026-12-08',
            'job_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['job_url' => 'Link lowongan harus berupa URL yang valid.']);

        $this->assertSame(0, Application::count());
    }

    public function test_lamaran_dengan_versi_teks_ditandai_punya_surat(): void
    {
        Application::open(
            ['company' => 'PT Teks', 'position' => 'AI Engineer', 'plain_letter_text' => 'Teks kolom isian', 'plain_letter_format' => 'id'],
            ApplicationStatus::Prepared,
            CarbonImmutable::parse('2026-12-01'),
        );

        $this->get('/lamaran')->assertInertia(fn (Assert $p) => $p
            ->where('applications.0.company', 'PT Teks')
            ->where('applications.0.has_letter', true));
    }

    public function test_baris_punya_link_lowongan_dan_tanda_pdf(): void
    {
        $withPdf = Application::open(['company' => 'PT A', 'position' => 'B', 'job_url' => 'https://contoh.test/jobs/1', 'letter_text' => 'Isi surat', 'letter_format' => 'id', 'letter_filename' => 'a.pdf'], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));
        $textOnly = Application::open(['company' => 'PT C', 'position' => 'D', 'plain_letter_text' => 'Versi teks', 'plain_letter_format' => 'id'], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));

        $this->get('/lamaran')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('today', fn ($today) => is_string($today) && strlen($today) === 10)
            ->where('applications', fn ($rows) => collect($rows)->firstWhere('id', $withPdf->id)['job_url'] === 'https://contoh.test/jobs/1'
                && collect($rows)->firstWhere('id', $withPdf->id)['has_pdf'] === true
                && collect($rows)->firstWhere('id', $textOnly->id)['has_pdf'] === false
                && collect($rows)->firstWhere('id', $textOnly->id)['job_url'] === null));
    }

    public function test_dilamar_dari_daftar_kembali_ke_daftar(): void
    {
        $application = Application::open(['company' => 'PT A', 'position' => 'B'], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));

        $this->post("/lamaran/{$application->id}/status", ['status' => 'dilamar', 'happened_on' => '2026-12-02'])
            ->assertRedirect("/lamaran/{$application->id}");

        $this->from('/lamaran?status=dilamar')
            ->post("/lamaran/{$application->id}/status", ['status' => 'tes', 'happened_on' => '2026-12-03'])
            ->assertRedirect('/lamaran?status=dilamar');
        $this->assertSame(ApplicationStatus::Test, $application->fresh()->status);
    }
}
