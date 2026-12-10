<?php

namespace Tests\Feature\Applications;

use App\Applications\ApplicationStatus;
use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApplicationDetailTest extends TestCase
{
    use RefreshDatabase;

    private function makeApplication(): Application
    {
        $app = Application::open([
            'company' => 'PT Maju Jaya', 'position' => 'Backend Developer',
            'letter_format' => 'id', 'letter_filename' => 'Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf', 'letter_text' => 'Isi surat',
        ], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));
        $app->changeStatus(ApplicationStatus::Applied, CarbonImmutable::parse('2026-12-02'), 'Lewat situs karier');

        return $app;
    }

    public function test_detail_menampilkan_riwayat_dan_surat(): void
    {
        $app = $this->makeApplication();

        $this->get("/lamaran/{$app->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Applications/Show')
            ->where('application.status', 'dilamar')
            ->has('application.events', 2)
            ->where('application.events.1.note', 'Lewat situs karier')
            ->where('application.letter.filename', 'Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf'));
    }

    public function test_ubah_status_menambah_riwayat(): void
    {
        $app = $this->makeApplication();

        $this->post("/lamaran/{$app->id}/status", ['status' => 'wawancara', 'happened_on' => '2026-12-20', 'note' => 'Online, jam 10.00'])
            ->assertRedirect()->assertSessionHas('flash.success', 'Status diperbarui.');

        $this->assertSame(ApplicationStatus::Interview, $app->fresh()->status);
        $this->assertCount(3, $app->fresh()->events);
    }

    public function test_simpan_data_dan_jawaban_penting(): void
    {
        $app = $this->makeApplication();

        $this->put("/lamaran/{$app->id}", [
            'company' => 'PT Maju Jaya', 'position' => 'Backend Developer', 'notes' => 'HR: Ibu Rina',
            'form_answers' => [['question' => 'Gaji yang diminta', 'answer' => 'Rp6.000.000']],
        ])->assertRedirect();

        $this->assertSame([['question' => 'Gaji yang diminta', 'answer' => 'Rp6.000.000']], $app->fresh()->form_answers);
        $this->put("/lamaran/{$app->id}", ['company' => 'PT Maju Jaya', 'position' => 'Backend Developer', 'form_answers' => [['question' => '', 'answer' => 'x']]])
            ->assertSessionHasErrors('form_answers.0.question');
    }

    public function test_unduh_surat_tersimpan(): void
    {
        $app = $this->makeApplication();

        $this->get("/lamaran/{$app->id}/surat")->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf"');

        $tanpaSurat = Application::open(['company' => 'PT B', 'position' => 'C'], ApplicationStatus::Applied, CarbonImmutable::parse('2026-12-01'));
        $this->get("/lamaran/{$tanpaSurat->id}/surat")->assertNotFound();
    }

    public function test_hapus_lamaran(): void
    {
        $app = $this->makeApplication();

        $this->delete("/lamaran/{$app->id}")->assertRedirect('/lamaran')->assertSessionHas('flash.success', 'Lamaran dihapus.');
        $this->assertSame(0, Application::count());
        $this->get("/lamaran/{$app->id}")->assertNotFound();
    }
}
