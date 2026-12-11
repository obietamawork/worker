<?php

namespace Tests\Feature\CoverLetter;

use App\Applications\ApplicationStatus;
use App\CoverLetter\CoverLetterBuilder;
use App\Models\Application;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyAnalysis;
use App\Profile\ProfileImporter;
use Carbon\CarbonImmutable;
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
            ->has('motivations', 7)
            ->where('motivations.6', ['code' => 'M7', 'label' => 'R&D'])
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

    public function test_pratinjau_mengembalikan_motivasi_dan_versi_teks(): void
    {
        $this->importFixture();

        $response = $this->postJson('/cover-letter/preview', $this->valid)
            ->assertOk()
            ->assertJsonPath('motivation', 'M1')
            ->assertJsonPath('reason_text', 'Motivasi M1 contoh.');

        $this->assertStringStartsWith('Dengan hormat,', $response->json('plain_text'));
    }

    public function test_pratinjau_tanpa_kalimat_motivasi(): void
    {
        $this->importFixture();

        $this->postJson('/cover-letter/preview', [...$this->valid, 'motivation' => 'tanpa'])
            ->assertOk()
            ->assertJsonPath('motivation', null)
            ->assertJsonPath('reason_text', '');
    }

    public function test_pilihan_motivasi_tidak_dikenal_ditolak(): void
    {
        $this->importFixture();

        $this->postJson('/cover-letter/preview', [...$this->valid, 'motivation' => 'M9'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.motivation.0', 'Kalimat motivasi harus salah satu dari M1-M7 atau "tanpa".');
    }

    public function test_pratinjau_dengan_snapshot_lama_tanpa_galat(): void
    {
        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        unset($data['cover_letter']['motivations'], $data['cover_letter']['text_a'], $data['cover_letter']['text_b']);
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $response = $this->postJson('/cover-letter/preview', $this->valid)
            ->assertOk()
            ->assertJsonPath('plain_text', null);

        $this->assertContains(CoverLetterBuilder::REIMPORT_WARNING, $response->json('warnings'));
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

    public function test_pratinjau_memperingatkan_karakter_yang_tidak_bisa_tampil(): void
    {
        $this->importFixture();

        $response = $this->postJson('/cover-letter/preview', ['reason' => 'Nilai ≥ 90 ✓'] + $this->valid)->assertOk();

        $warning = 'Karakter berikut tidak bisa tampil di PDF dan akan menjadi "?": ≥ ✓';
        $this->assertContains($warning, $response->json('warnings'));
        $this->assertSame([$warning], $response->json('pdf_warnings'));
    }

    public function test_ukur_ulang_teks_yang_diedit(): void
    {
        $this->postJson('/cover-letter/measure', ['text' => "Surat pendek\n\nHormat saya"])
            ->assertOk()
            ->assertExactJson(['pages' => 1, 'warnings' => []]);

        $long = $this->postJson('/cover-letter/measure', ['text' => str_repeat("Paragraf panjang hasil edit.\n\n", 80).'Nilai ≥ 90'])
            ->assertOk();

        $this->assertGreaterThan(1, $long->json('pages'));
        $this->assertSame([
            'Surat lebih dari satu halaman',
            'Karakter berikut tidak bisa tampil di PDF dan akan menjadi "?": ≥',
        ], $long->json('warnings'));
    }

    public function test_ukur_ulang_menolak_teks_kosong(): void
    {
        $this->postJson('/cover-letter/measure', ['text' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['text']);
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

    public function test_isian_dari_lowongan(): void
    {
        $vacancy = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'pantauan',
            'company' => 'PT Contoh Maju', 'position' => 'Backend Developer', 'ad_text' => 'Kualifikasi: pengalaman Laravel', 'read_status' => 'ok',
        ]);

        $this->get('/cover-letter?lowongan='.$vacancy->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('prefill.company', 'PT Contoh Maju')
            ->where('prefill.position', 'Backend Developer')
            ->where('prefill.source', 'career.contoh.test')
            ->where('prefill.adText', 'Kualifikasi: pengalaman Laravel')
            ->where('prefill.format', 'id')
            ->where('prefill.vacancyId', $vacancy->id)
            ->where('prefill.reason', null));
    }

    public function test_prefill_memuat_kalimat_ai_sesuai_bahasa(): void
    {
        $id = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/1', 'domain' => 'career.contoh.test', 'source' => 'pantauan',
            'company' => 'PT Contoh Maju', 'position' => 'Backend Developer', 'ad_text' => 'Kualifikasi: pengalaman Laravel', 'read_status' => 'ok',
        ]);
        $en = Vacancy::create([
            'url' => 'https://career.contoh.test/jobs/2', 'domain' => 'career.contoh.test', 'source' => 'pantauan',
            'company' => 'PT Global', 'position' => 'Backend Developer', 'read_status' => 'ok',
            'ad_text' => "Requirements: experience with Laravel.\nQualifications: you will build APIs. We are a growing team.",
        ]);
        foreach ([$id, $en] as $vacancy) {
            VacancyAnalysis::create(['vacancy_id' => $vacancy->id, 'status' => 'ok', 'model' => 'm/x', 'cost' => 0.0002, 'result' => [
                'company_fact' => 'fakta', 'sentence_id' => 'Kalimat bahasa Indonesia.', 'sentence_en' => 'English sentence.',
            ]]);
        }

        $this->get('/cover-letter?lowongan='.$id->id)->assertInertia(fn (Assert $p) => $p->where('prefill.reason', 'Kalimat bahasa Indonesia.'));
        $this->get('/cover-letter?lowongan='.$en->id)->assertInertia(fn (Assert $p) => $p
            ->where('prefill.format', 'en')
            ->where('prefill.reason', 'English sentence.'));
    }

    public function test_isian_dari_lamaran(): void
    {
        $application = Application::open(['company' => 'PT Lamaran', 'position' => 'Data Analyst'], ApplicationStatus::Prepared, CarbonImmutable::parse('2026-12-01'));

        $this->get('/cover-letter?lamaran='.$application->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('prefill.company', 'PT Lamaran')
            ->where('prefill.position', 'Data Analyst')
            ->where('prefill.adText', null)
            ->where('prefill.vacancyId', null)
            ->where('prefill.reason', null));
    }

    public function test_lowongan_tidak_ada(): void
    {
        $this->get('/cover-letter?lowongan=999')->assertOk()->assertInertia(fn (Assert $p) => $p->where('prefill', null));
        $this->get('/cover-letter')->assertOk()->assertInertia(fn (Assert $p) => $p->where('prefill', null));
    }
}
