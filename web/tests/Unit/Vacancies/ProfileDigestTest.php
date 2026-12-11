<?php

namespace Tests\Unit\Vacancies;

use App\Profile\Profile;
use App\Profile\ProfileImporter;
use App\Vacancies\Analysis\ProfileDigest;
use Tests\Concerns\ReadsProfileFixtures;
use Tests\TestCase;

/** Memakai Tests\TestCase karena profil fixture dibaca lewat container. */
class ProfileDigestTest extends TestCase
{
    use ReadsProfileFixtures;

    private Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = app(ProfileImporter::class)->read($this->fixtureDir());
    }

    public function test_ringkasan_memuat_fakta_profesional(): void
    {
        $text = (new ProfileDigest)->from($this->profile);

        $this->assertStringStartsWith("Program studi: Teknik Informatika\nIPK: 3,40\nTahun lulus: 2025\n", $text);
        $this->assertStringContainsString('## Pendidikan', $text);
        $this->assertStringContainsString('Universitas Contoh | 2020 - 2024', $text);
        $this->assertStringContainsString('S1 Informatika, IPK 3,50 | Lulus 2024', $text);
        $this->assertStringContainsString('Staf IT, PT Contoh Jaya | Januari 2024 - sekarang', $text);
        $this->assertStringContainsString('- Aplikasi absensi (PHP, MySQL): dipakai 40 karyawan setiap hari.', $text);
        $this->assertStringContainsString('Teknis: PHP, MySQL, jaringan komputer', $text);
        $this->assertStringNotContainsString('**', $text);
    }

    public function test_ringkasan_tanpa_data_pribadi(): void
    {
        $text = (new ProfileDigest)->from($this->profile);

        foreach (['Budi Contoh', 'budi.contoh@example.com', '800-0000-0000', '+62', 'linkedin.com', 'github.com', 'Jl. Contoh', '5 Maret 2002', 'Versi Bisnis', 'Staf IT | Jaringan'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
    }

    public function test_data_pribadi_di_dalam_bagian_dihapus(): void
    {
        $data = $this->profile->toArray();
        $data['cv']['id']['sections'][0]['blocks'] = [[
            'type' => 'paragraph',
            'lines' => [
                'BUDI CONTOH adalah lulusan informatika.',
                'Hubungi budi@contoh.test, 0812-3456-7890, +62 800 0000 0000, (0271) 123456, atau https://budi.contoh.test/portofolio dan github.com/budicontoh.',
                'NIK 3310010101010001.',
            ],
        ]];

        $text = (new ProfileDigest)->from(Profile::fromArray($data));

        $this->assertStringContainsString('[nama] adalah lulusan informatika.', $text);
        foreach (['budi@contoh.test', '0812', '+62', '0271', '123456', 'https://', 'github.com', '3310010101010001'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
    }

    public function test_tanpa_cv_hanya_bank_jawaban(): void
    {
        $data = $this->profile->toArray();
        $data['cv'] = null;

        $this->assertSame("Program studi: Teknik Informatika\nIPK: 3,40\nTahun lulus: 2025", (new ProfileDigest)->from(Profile::fromArray($data)));
    }

    public function test_tanpa_cv_dan_bank_jawaban_null(): void
    {
        $data = $this->profile->toArray();
        $data['cv'] = null;
        $data['bank_jawaban'] = null;

        $this->assertNull((new ProfileDigest)->from(Profile::fromArray($data)));
    }

    public function test_dipotong_sesuai_batas(): void
    {
        $data = $this->profile->toArray();
        $data['cv']['id']['sections'][0]['blocks'] = [['type' => 'paragraph', 'lines' => [str_repeat('kata ', 2000)]]];

        $this->assertLessThanOrEqual(ProfileDigest::MAX, mb_strlen((new ProfileDigest)->from(Profile::fromArray($data))));
    }
}
