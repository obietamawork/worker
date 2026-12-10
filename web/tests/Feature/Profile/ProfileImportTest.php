<?php

namespace Tests\Feature\Profile;

use App\CoverLetter\LetterFormat;
use App\CoverLetter\MotivationCode;
use App\CoverLetter\RoleCode;
use App\Cv\CvLanguage;
use App\Models\ProfileSnapshot;
use App\Profile\ProfileImporter;
use App\Profile\ProfileImportException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use LogicException;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class ProfileImportTest extends TestCase
{
    use ReadsProfileFixtures;
    use RefreshDatabase;

    private ?string $tempDir = null;

    protected function tearDown(): void
    {
        if ($this->tempDir !== null) {
            File::deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    public function test_perintah_impor_menyimpan_snapshot(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);

        $this->artisan('profil:impor')->assertSuccessful();

        $this->assertSame('Klaten, 5 Maret 2002', ProfileSnapshot::current()->birthPlaceDate());
        $this->assertNotNull(ProfileSnapshot::latestImportedAt());
    }

    public function test_profil_menyediakan_isi_dokumen(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->artisan('profil:impor')->assertSuccessful();

        $profile = ProfileSnapshot::current();

        $this->assertStringContainsString('Lampiran : {jumlah_lampiran} berkas', $profile->template(LetterFormat::Indonesian));
        $this->assertStringContainsString('Dear {penerima},', $profile->template(LetterFormat::English));
        $this->assertStringStartsWith('Example R2 paragraph', $profile->paragraph(RoleCode::R2, LetterFormat::English));
        $this->assertStringStartsWith('Paragraf R4 contoh', $profile->paragraph(RoleCode::R4, LetterFormat::Indonesian));
        $this->assertSame('Saya juga pernah menjadi ketua panitia acara kampus.', $profile->mtSentence(LetterFormat::Indonesian));
        $this->assertStringStartsWith('Dengan surat ini', $profile->noSourceSentence());
        $this->assertSame('Jl. Contoh No. 1, Klaten 57400', $profile->address());
        $this->assertSame(['CV', 'Pas foto', 'SKCK'], $profile->availableAttachments());
        $this->assertSame('2026-01-01', $profile->expiryOf('SKCK')?->toDateString());
        $this->assertNull($profile->expiryOf('CV'));
        $this->assertTrue($profile->hasLetterAddons());
        $this->assertSame('Example M4 motivation.', $profile->motivation(MotivationCode::M4, LetterFormat::English));
        $this->assertStringStartsWith('Dengan hormat,', $profile->textTemplate(LetterFormat::Indonesian));
    }

    public function test_file_hilang_gagal_dan_snapshot_lama_tetap(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->artisan('profil:impor')->assertSuccessful();

        $this->tempDir = sys_get_temp_dir().'/profil-'.uniqid();
        File::makeDirectory($this->tempDir);
        File::copy($this->fixtureDir().'/CoverLetter.md', $this->tempDir.'/CoverLetter.md');
        config(['lamaran.profile_path' => $this->tempDir]);

        $this->artisan('profil:impor')
            ->expectsOutputToContain('DataPribadi.md')
            ->assertFailed();

        $this->assertSame(1, ProfileSnapshot::count());
        $this->assertSame('Klaten, 5 Maret 2002', ProfileSnapshot::current()->birthPlaceDate());
    }

    public function test_bank_jawaban_ikut_diimpor(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->artisan('profil:impor')->assertSuccessful();

        $profile = ProfileSnapshot::current();
        $this->assertSame('Data diri', $profile->answerBank()[0]['name']);
        $this->assertSame('2002-03-05', $profile->birthDate()->toDateString());
        $this->assertNull($profile->nik());
        $this->assertSame(['CV', 'Pas foto', 'Ijazah S1', 'SKCK'], array_column($profile->attachments(), 'name'));
    }

    public function test_bank_jawaban_hilang_gagal_dan_snapshot_lama_tetap(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->artisan('profil:impor')->assertSuccessful();

        $this->tempDir = sys_get_temp_dir().'/profil-'.uniqid();
        File::makeDirectory($this->tempDir);
        File::copy($this->fixtureDir().'/CoverLetter.md', $this->tempDir.'/CoverLetter.md');
        File::copy($this->fixtureDir().'/DataPribadi.md', $this->tempDir.'/DataPribadi.md');
        config(['lamaran.profile_path' => $this->tempDir]);

        $this->artisan('profil:impor')->expectsOutputToContain('BankJawaban.md tidak ditemukan')->assertFailed();
        $this->assertSame(1, ProfileSnapshot::count());
    }

    public function test_snapshot_lama_tanpa_bank_jawaban_tetap_terbaca(): void
    {
        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        unset($data['bank_jawaban'], $data['data_pribadi']['nik']);
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $profile = ProfileSnapshot::current();
        $this->assertNull($profile->answerBank());
        $this->assertNull($profile->nik());
        $this->assertSame(['CV', 'Pas foto', 'SKCK'], $profile->availableAttachments());
    }

    public function test_folder_tidak_ada_memberi_pesan_jelas(): void
    {
        try {
            app(ProfileImporter::class)->import('/folder/yang/tidak/ada');
            $this->fail('ProfileImportException tidak dilempar');
        } catch (ProfileImportException $e) {
            $this->assertStringContainsString('Folder dokumen profil tidak ditemukan', implode("\n", $e->problems()));
        }

        $this->assertNull(ProfileSnapshot::current());
    }

    public function test_isi_dokumen_rusak_dilaporkan_lewat_import_exception(): void
    {
        $this->tempDir = sys_get_temp_dir().'/profil-'.uniqid();
        File::makeDirectory($this->tempDir);
        File::put($this->tempDir.'/CoverLetter.md', '# kosong');
        File::copy($this->fixtureDir().'/DataPribadi.md', $this->tempDir.'/DataPribadi.md');

        try {
            app(ProfileImporter::class)->import($this->tempDir);
            $this->fail('ProfileImportException tidak dilempar');
        } catch (ProfileImportException $e) {
            $this->assertStringContainsString('CoverLetter.md: template "Format A"', implode("\n", $e->problems()));
        }
    }

    public function test_cv_resume_dan_foto_ikut_diimpor(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->artisan('profil:impor')->assertSuccessful();

        $profile = ProfileSnapshot::current();
        $this->assertTrue($profile->hasCv());
        $this->assertSame('Budi Contoh', $profile->cv(CvLanguage::Indonesian)['name']);
        $this->assertSame('Summary', $profile->cv(CvLanguage::English)['sections'][0]['title']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $profile->cvPhotoDataUri());
    }

    public function test_foto_hilang_menggagalkan_impor(): void
    {
        $dir = $this->copyFixtures();
        File::delete($dir.'/foto_3x4.jpg');

        $this->assertImportFails($dir, 'foto_3x4.jpg tidak ditemukan');
    }

    public function test_foto_bukan_gambar_menggagalkan_impor(): void
    {
        $dir = $this->copyFixtures();
        File::put($dir.'/foto_3x4.jpg', 'ini bukan gambar');

        $this->assertImportFails($dir, 'foto_3x4.jpg bukan gambar JPEG atau PNG');
    }

    public function test_foto_lebih_dari_2_mb_menggagalkan_impor(): void
    {
        $dir = $this->copyFixtures();
        File::put($dir.'/foto_3x4.jpg', str_repeat('a', 2 * 1024 * 1024 + 1));

        $this->assertImportFails($dir, 'foto_3x4.jpg lebih dari 2 MB');
    }

    public function test_resume_rusak_dilaporkan_dengan_nama_file(): void
    {
        $dir = $this->copyFixtures();
        File::put($dir.'/Resume.md', '# kosong');

        $this->assertImportFails($dir, 'Resume.md baris 1:');
    }

    public function test_snapshot_lama_tanpa_cv_tetap_terbaca(): void
    {
        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        unset($data['cv']);
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $profile = ProfileSnapshot::current();
        $this->assertFalse($profile->hasCv());

        $this->expectException(LogicException::class);
        $profile->cv(CvLanguage::Indonesian);
    }

    public function test_snapshot_lama_tanpa_kalimat_motivasi_tetap_terbaca(): void
    {
        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        unset($data['cover_letter']['motivations'], $data['cover_letter']['text_a'], $data['cover_letter']['text_b']);
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $profile = ProfileSnapshot::current();
        $this->assertFalse($profile->hasLetterAddons());
        $this->assertStringContainsString('Lampiran : {jumlah_lampiran} berkas', $profile->template(LetterFormat::Indonesian));
    }

    private function copyFixtures(): string
    {
        $this->tempDir = sys_get_temp_dir().'/profil-'.uniqid();
        File::copyDirectory($this->fixtureDir(), $this->tempDir);

        return $this->tempDir;
    }

    private function assertImportFails(string $dir, string $expected): void
    {
        try {
            app(ProfileImporter::class)->import($dir);
            $this->fail('ProfileImportException tidak dilempar');
        } catch (ProfileImportException $e) {
            $this->assertStringContainsString($expected, implode("\n", $e->problems()));
        }

        $this->assertNull(ProfileSnapshot::current());
    }
}
