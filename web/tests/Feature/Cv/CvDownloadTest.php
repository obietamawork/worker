<?php

namespace Tests\Feature\Cv;

use App\Models\ProfileSnapshot;
use App\Profile\ProfileImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class CvDownloadTest extends TestCase
{
    use ReadsProfileFixtures;
    use RefreshDatabase;

    /** Impor tanpa menghitung jumlah halaman (lebih cepat, dan sama seperti snapshot tanpa cv_pages). */
    private function importWithoutPageCheck(): void
    {
        app(ProfileImporter::class)->import($this->fixtureDir());
    }

    public function test_unduh_keempat_dokumen(): void
    {
        $this->importWithoutPageCheck();

        $cases = [
            ['cv', 'id', 'CV_Budi_Contoh_ID.pdf'],
            ['cv', 'en', 'CV_Budi_Contoh_EN.pdf'],
            ['resume', 'id', 'Resume_Budi_Contoh_ID.pdf'],
            ['resume', 'en', 'Resume_Budi_Contoh_EN.pdf'],
        ];

        foreach ($cases as [$kind, $lang, $file]) {
            $response = $this->get("/dokumen/{$kind}/{$lang}");

            $response->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'attachment; filename="'.$file.'"');
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_versi_lewat_query(): void
    {
        $this->importWithoutPageCheck();

        $this->get('/dokumen/cv/id?versi=bisnis')->assertOk();
        $this->get('/dokumen/resume/en?versi=teknologi')->assertOk();
    }

    public function test_nilai_tidak_dikenal_404(): void
    {
        $this->importWithoutPageCheck();

        $this->get('/dokumen/surat/id')->assertNotFound();
        $this->get('/dokumen/cv/jp')->assertNotFound();
        $this->get('/dokumen/cv/id?versi=lain')->assertNotFound();
        $this->get('/dokumen/cv/id?versi[]=bisnis')->assertNotFound();
    }

    public function test_belum_impor_404(): void
    {
        $this->get('/dokumen/cv/id')->assertNotFound();
    }

    public function test_snapshot_tanpa_cv_404(): void
    {
        $data = app(ProfileImporter::class)->read($this->fixtureDir())->toArray();
        unset($data['cv']);
        ProfileSnapshot::create(['data' => $data, 'imported_at' => now()]);

        $this->get('/dokumen/cv/id')->assertNotFound();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->component('Home')->where('cv', null));
    }

    public function test_beranda_tanpa_snapshot_cv_null(): void
    {
        $this->get('/')->assertInertia(fn (Assert $p) => $p->component('Home')->where('cv', null));
    }

    public function test_beranda_setelah_impor_menampilkan_jumlah_halaman(): void
    {
        config(['lamaran.profile_path' => $this->fixtureDir()]);
        $this->post('/pengaturan/impor')->assertSessionHas('flash.success');

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->component('Home')
            ->where('cv.pages', fn ($pages) => count($pages) === 8 && $pages['cv.id.teknologi'] === 1));
    }

    public function test_beranda_tanpa_jumlah_halaman_tetap_menampilkan_tombol(): void
    {
        $this->importWithoutPageCheck();

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->component('Home')
            ->where('cv', fn ($cv) => $cv !== null)
            ->where('cv.pages', null));
    }
}
