<?php

namespace Tests\Feature\Cv;

use App\Cv\CvPageCheck;
use App\Models\ProfileSnapshot;
use App\Profile\ProfileImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class CvPageCheckTest extends TestCase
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

    /** Fixture dengan CV.md yang sengaja dibuat lebih dari dua halaman. */
    private function longCvDir(): string
    {
        $this->tempDir = sys_get_temp_dir().'/profil-'.uniqid();
        File::copyDirectory($this->fixtureDir(), $this->tempDir);

        $bullets = '';
        for ($i = 1; $i <= 250; $i++) {
            $bullets .= "- Butir panjang nomor {$i} untuk menguji jumlah halaman, berisi teks yang cukup panjang agar membungkus ke baris berikutnya.\n";
        }

        $cv = File::get($this->tempDir.'/CV.md');
        File::put($this->tempDir.'/CV.md', str_replace(
            "- Menyusun panduan pemakaian untuk staf baru.\n",
            "- Menyusun panduan pemakaian untuk staf baru.\n".$bullets,
            $cv,
        ));

        return $this->tempDir;
    }

    public function test_impor_dari_pengaturan_menyimpan_jumlah_halaman(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);

        $this->post('/pengaturan/impor')
            ->assertSessionHas('flash.success', 'Dokumen profil berhasil diimpor.');

        $pages = ProfileSnapshot::currentCvPages();
        $this->assertCount(8, $pages);
        $this->assertSame(1, $pages['resume.en.bisnis']);
    }

    public function test_dokumen_lebih_dari_dua_halaman_memberi_peringatan(): void
    {
        config(['lamaran.profile_path' => $this->longCvDir()]);

        $this->post('/pengaturan/impor')->assertSessionHas('flash.success', fn (string $message) => str_contains($message, 'Perhatikan: CV ID versi Teknologi:')
            && str_contains($message, 'halaman')
            && ! str_contains($message, 'EN versi'));
    }

    public function test_perintah_impor_menampilkan_peringatan(): void
    {
        config(['lamaran.profile_path' => $this->longCvDir()]);

        $this->artisan('profil:impor')
            ->expectsOutputToContain('Resume ID versi Bisnis:')
            ->assertSuccessful();
    }

    public function test_gagal_menghitung_tidak_menggagalkan_impor(): void
    {
        Exceptions::fake();

        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        $data['cv']['id'] = ['rusak' => true];
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $this->assertSame(['Jumlah halaman CV dan Resume tidak bisa dihitung.'], app(CvPageCheck::class)->recordLatest());
        $this->assertNull(ProfileSnapshot::currentCvPages());
        Exceptions::assertReportedCount(1);
    }
}
