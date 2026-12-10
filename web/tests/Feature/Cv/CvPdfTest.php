<?php

namespace Tests\Feature\Cv;

use App\Cv\CvKind;
use App\Cv\CvLanguage;
use App\Cv\CvPdf;
use App\Cv\CvVariant;
use App\Profile\Profile;
use App\Profile\ProfileImporter;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

class CvPdfTest extends TestCase
{
    use ReadsProfileFixtures;

    private function profile(): Profile
    {
        return app(ProfileImporter::class)->read($this->fixtureDir());
    }

    private function pdf(): CvPdf
    {
        return app(CvPdf::class);
    }

    public function test_html_memuat_kepala_dan_tidak_memuat_versi_bisnis(): void
    {
        $profile = $this->profile();

        foreach (CvKind::cases() as $kind) {
            foreach (CvLanguage::cases() as $language) {
                foreach (CvVariant::cases() as $variant) {
                    $html = $this->pdf()->html($profile, $kind, $language, $variant);

                    $this->assertStringContainsString('Budi Contoh', $html);
                    $this->assertStringNotContainsString('Versi Bisnis', $html);
                    $this->assertStringNotContainsString('Urutan bagian', $html);
                }
            }
        }

        $html = $this->pdf()->html($profile, CvKind::Cv, CvLanguage::Indonesian, CvVariant::Technology);
        $this->assertStringContainsString('<title>CV - Budi Contoh</title>', $html);
        $this->assertStringContainsString('Staf IT | Jaringan dan Aplikasi Web', $html);
        $this->assertStringContainsString('>Pendidikan<', $html);
        $this->assertStringContainsString('href="mailto:budi.contoh@example.com"', $html);

        $resume = $this->pdf()->html($profile, CvKind::Resume, CvLanguage::English, CvVariant::Technology);
        $this->assertStringContainsString('<title>Resume - Budi Contoh</title>', $resume);
        $this->assertStringContainsString('>Education<', $resume);
    }

    public function test_html_bisnis_memakai_judul_bisnis(): void
    {
        $profile = $this->profile();

        $id = $this->pdf()->html($profile, CvKind::Cv, CvLanguage::Indonesian, CvVariant::Business);
        $this->assertStringContainsString('Fresh Graduate | Penjualan dan Teknologi', $id);
        $this->assertStringNotContainsString('Staf IT | Jaringan dan Aplikasi Web', $id);

        $en = $this->pdf()->html($profile, CvKind::Resume, CvLanguage::English, CvVariant::Business);
        $this->assertStringContainsString('Fresh Graduate | Sales and Technology', $en);
    }

    public function test_cv_memuat_foto_dan_resume_tidak(): void
    {
        $profile = $this->profile();

        $cvHtml = $this->pdf()->html($profile, CvKind::Cv, CvLanguage::English, CvVariant::Technology);
        $resumeHtml = $this->pdf()->html($profile, CvKind::Resume, CvLanguage::Indonesian, CvVariant::Technology);
        $this->assertStringContainsString('<img src="data:image/jpeg;base64,', $cvHtml);
        $this->assertStringNotContainsString('<img', $resumeHtml);

        $cvBytes = $this->pdf()->render($profile, CvKind::Cv, CvLanguage::English, CvVariant::Technology)['bytes'];
        $resumeBytes = $this->pdf()->render($profile, CvKind::Resume, CvLanguage::Indonesian, CvVariant::Technology)['bytes'];
        $this->assertStringContainsString('/Subtype /Image', $cvBytes);
        $this->assertStringNotContainsString('/Subtype /Image', $resumeBytes);
    }

    public function test_pdf_memakai_source_sans_3(): void
    {
        $bytes = $this->pdf()->render($this->profile(), CvKind::Resume, CvLanguage::English, CvVariant::Technology)['bytes'];

        $this->assertStringContainsString('SourceSans3', $bytes);
    }

    public function test_pdf_fixture_satu_halaman(): void
    {
        $out = $this->pdf()->render($this->profile(), CvKind::Cv, CvLanguage::Indonesian, CvVariant::Business);

        $this->assertStringStartsWith('%PDF', $out['bytes']);
        $this->assertSame(1, $out['pages']);
    }

    public function test_nama_file(): void
    {
        $profile = $this->profile();

        $this->assertSame('CV_Budi_Contoh_ID.pdf', $this->pdf()->fileName($profile, CvKind::Cv, CvLanguage::Indonesian));
        $this->assertSame('Resume_Budi_Contoh_EN.pdf', $this->pdf()->fileName($profile, CvKind::Resume, CvLanguage::English));
    }
}
