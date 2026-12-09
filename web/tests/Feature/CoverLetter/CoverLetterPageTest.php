<?php

namespace Tests\Feature\CoverLetter;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class CoverLetterPageTest extends TestCase
{
    use ReadsProfileFixtures;
    use RefreshDatabase;

    private array $valid = [
        'company' => 'PT Maju Jaya',
        'position' => 'Backend Developer',
        'format' => 'id',
        'attachments' => ['CV', 'Pas foto'],
    ];

    private function importFixture(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->artisan('profil:impor')->assertSuccessful();
    }

    public function test_tanpa_profil_halaman_memberi_tahu_dan_pratinjau_409(): void
    {
        $this->get('/cover-letter')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('CoverLetter/Create')
            ->where('profileReady', false));

        $this->postJson('/cover-letter/preview', $this->valid)
            ->assertStatus(409)
            ->assertJson(['message' => 'Dokumen profil belum diimpor. Buka Pengaturan → Impor ulang dokumen.']);
    }

    public function test_halaman_menampilkan_lampiran_yang_ada_dan_pilihan_paragraf(): void
    {
        $this->importFixture();

        $this->get('/cover-letter')->assertInertia(fn (Assert $p) => $p
            ->component('CoverLetter/Create')
            ->where('profileReady', true)
            ->where('attachments', ['CV', 'Pas foto', 'SKCK'])
            ->where('paragraphs.0', ['code' => 'R1', 'label' => 'Developer / Software Engineer'])
            ->has('paragraphs', 4)
            ->where('defaults.recipient', ['id' => 'Bapak/Ibu Pimpinan HRD', 'en' => 'Hiring Team']));
    }

    public function test_validasi_isian_wajib_dengan_pesan_indonesia(): void
    {
        $this->importFixture();

        $this->postJson('/cover-letter/preview', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company', 'position', 'format'])
            ->assertJsonPath('errors.company.0', 'Nama perusahaan wajib diisi.');
    }

    public function test_lampiran_di_luar_daftar_ditolak(): void
    {
        $this->importFixture();

        $this->postJson('/cover-letter/preview', ['attachments' => ['Dokumen Palsu']] + $this->valid)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['attachments.0']);

        $this->postJson('/cover-letter/preview', ['attachments' => ['Ijazah S1']] + $this->valid)
            ->assertStatus(422);
    }

    public function test_batas_panjang_isian(): void
    {
        $this->importFixture();

        $this->postJson('/cover-letter/preview', ['reason' => str_repeat('a', 601)] + $this->valid)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->postJson('/cover-letter/preview', ['paragraph' => 'R9'] + $this->valid)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['paragraph']);
    }

    public function test_pratinjau_mengembalikan_surat(): void
    {
        $this->importFixture();

        $this->postJson('/cover-letter/preview', $this->valid)
            ->assertOk()
            ->assertJsonStructure(['text', 'paragraph', 'warnings', 'filename', 'pages'])
            ->assertJsonPath('paragraph', 'R1')
            ->assertJsonPath('filename', 'Surat_Lamaran_PT_Maju_Jaya_Backend_Developer.pdf')
            ->assertJsonPath('pages', 1)
            ->assertJsonPath('warnings', []);
    }

    public function test_pratinjau_paragraf_manual_dan_peringatan_skck(): void
    {
        $this->importFixture();

        $response = $this->postJson('/cover-letter/preview', ['paragraph' => 'R3', 'attachments' => ['SKCK']] + $this->valid)->assertOk();

        $response->assertJsonPath('paragraph', 'R3');
        $this->assertContains('SKCK sudah kedaluwarsa (berlaku sampai 1 Januari 2026)', $response->json('warnings'));
    }

    public function test_pratinjau_surat_panjang_memberi_peringatan_halaman(): void
    {
        $this->importFixture();
        config(['lamaran.default_recipient.id' => str_repeat("Bapak/Ibu Pimpinan HRD\n", 60)]);

        $response = $this->postJson('/cover-letter/preview', $this->valid)->assertOk();

        $this->assertGreaterThan(1, $response->json('pages'));
        $this->assertContains('Surat lebih dari satu halaman', $response->json('warnings'));
    }

    public function test_unduh_pdf(): void
    {
        $response = $this->post('/cover-letter/pdf', ['text' => 'Isi', 'filename' => 'Surat_Lamaran_A_B.pdf'])
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="Surat_Lamaran_A_B.pdf"');

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_unduh_pdf_menolak_nama_file_berbahaya(): void
    {
        $this->post('/cover-letter/pdf', ['text' => 'Isi', 'filename' => '../x.pdf'])->assertSessionHasErrors('filename');
        $this->post('/cover-letter/pdf', ['text' => 'Isi', 'filename' => "a.pdf\"\r\nX: y"])->assertSessionHasErrors('filename');
        $this->post('/cover-letter/pdf', ['text' => '', 'filename' => 'a.pdf'])->assertSessionHasErrors('text');
    }
}
