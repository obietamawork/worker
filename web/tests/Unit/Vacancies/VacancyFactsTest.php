<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Reading\VacancyFacts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VacancyFactsTest extends TestCase
{
    private function facts(string $text): array
    {
        return (new VacancyFacts)->extract($text);
    }

    /** @return array<string, array{string, ?float}> */
    public static function ipk(): array
    {
        return [
            'koma' => ['IPK min. 3,00', 3.0],
            'minimal titik' => ['IPK minimal 3.0', 3.0],
            'gpa' => ['GPA min 3.00', 3.0],
            'minimum gpa of' => ['minimum GPA of 3.0', 3.0],
            'lebih dari sama dengan' => ['IPK ≥ 2,75', 2.75],
            'tanpa angka' => ['IPK yang baik', null],
            'tanpa desimal' => ['IPK 4', null],
        ];
    }

    #[DataProvider('ipk')]
    public function test_ipk_minimal(string $text, ?float $expected): void
    {
        $this->assertSame($expected, $this->facts($text)['ipk_min']);
    }

    /** @return array<string, array{string, ?int}> */
    public static function usia(): array
    {
        return [
            'usia maks' => ['usia maks. 25 tahun', 25],
            'maksimal' => ['maksimal 27 tahun', 27],
            'max age' => ['max. age 25', 25],
            'th' => ['usia maksimal 30 th', 30],
        ];
    }

    #[DataProvider('usia')]
    public function test_usia_maksimal(string $text, ?int $expected): void
    {
        $this->assertSame($expected, $this->facts($text)['age_max']);
    }

    /** @return array<string, array{string, ?int}> */
    public static function pengalaman(): array
    {
        return [
            'minimal 2 tahun' => ['pengalaman minimal 2 tahun', 2],
            'min 1 tahun pengalaman' => ['min. 1 tahun pengalaman', 1],
            'years of experience' => ['2+ years of experience', 2],
            'fresh graduate' => ['Fresh graduate are welcome', 0],
        ];
    }

    #[DataProvider('pengalaman')]
    public function test_pengalaman_minimal(string $text, ?int $expected): void
    {
        $this->assertSame($expected, $this->facts($text)['experience_min']);
    }

    /** @return array<string, array{string, ?array{0: int, 1: int}}> */
    public static function tahunLulus(): array
    {
        return [
            'strip' => ['lulusan 2025-2026', [2025, 2026]],
            'garis miring' => ['lulusan tahun 2024/2025', [2024, 2025]],
            'graduated or' => ['graduated in 2025 or 2026', [2025, 2026]],
            'satu tahun' => ['fresh graduate 2026', [2026, 2026]],
            'bukan kelulusan' => ['Didirikan tahun 2026', null],
            // Batas terbuka: bukan satu tahun saja, supaya lulusan 2025 tidak ditolak keliru.
            'ke atas' => ['Lulusan tahun 2023 ke atas', [2023, 9999]],
            'keatas' => ['angkatan 2020 keatas', [2020, 9999]],
            'or later' => ['graduated in 2024 or later', [2024, 9999]],
            'minimal lulusan' => ['Minimal lulusan 2022', [2022, 9999]],
            'ke bawah' => ['lulusan 2020 ke bawah', [1900, 2020]],
            'maksimal lulusan' => ['maksimal lulusan tahun 2021', [1900, 2021]],
        ];
    }

    #[DataProvider('tahunLulus')]
    public function test_tahun_lulus(string $text, ?array $expected): void
    {
        $this->assertSame($expected, $this->facts($text)['grad_years']);
    }

    public function test_jurusan(): void
    {
        $this->assertStringContainsString('Teknik Informatika', (string) $this->facts('S1 Teknik Informatika, Sistem Informasi, atau jurusan terkait')['majors']);
    }

    /** @return array<string, array{string, string}> */
    public static function ikatan(): array
    {
        return [
            'ikatan dinas' => ['Bersedia menjalani ikatan dinas 2 tahun', 'ikatan dinas 2 tahun'],
            'service bond' => ['service bond 1 year', 'service bond'],
            // Rancangan 5.2: "bond" dan denda/penalty di dekat kontrak juga ikatan.
            'denda kontrak' => ['Kontrak 2 tahun, denda Rp20.000.000 apabila resign sebelum masa kontrak berakhir.', 'denda'],
            'penalty' => ['A penalty applies if you resign before the contract ends.', 'penalty'],
            'bond saja' => ['There is a 2-year bond for this program.', 'bond'],
        ];
    }

    public function test_bonus_dan_denda_lain_bukan_ikatan(): void
    {
        $this->assertNull($this->facts('Gaji pokok, bonus tahunan, dan team bonding.')['bond']);
        $this->assertNull($this->facts('Membantu penagihan denda keterlambatan pelanggan.')['bond']);
    }

    #[DataProvider('ikatan')]
    public function test_ikatan_dinas(string $text, string $expected): void
    {
        $this->assertStringContainsString($expected, (string) $this->facts($text)['bond']);
    }

    /** @return array<string, array{string}> */
    public static function ijazah(): array
    {
        return [
            'ditahan' => ['ijazah asli ditahan selama kontrak'],
            'jaminan' => ['jaminan ijazah'],
        ];
    }

    #[DataProvider('ijazah')]
    public function test_penahanan_ijazah(string $text): void
    {
        $this->assertNotNull($this->facts($text)['diploma_hold']);
    }

    /** @return array<string, array{string, ?string}> */
    public static function gaji(): array
    {
        return [
            'rentang' => ['Gaji Rp 4.500.000 - Rp 6.000.000', 'Rp4.500.000 - Rp6.000.000'],
            'idr koma' => ['salary: IDR 8,000,000', 'Rp8.000.000'],
            'tanpa angka' => ['gaji menarik', null],
            // Sen di belakang tidak boleh ikut jadi angka (bukan Rp450.000.000).
            'sen koma' => ['Gaji Rp4.500.000,00 per bulan', 'Rp4.500.000'],
            'sen titik' => ['salary IDR 8,000,000.00', 'Rp8.000.000'],
        ];
    }

    #[DataProvider('gaji')]
    public function test_gaji(string $text, ?string $expected): void
    {
        $this->assertSame($expected, $this->facts($text)['salary']);
    }

    /** @return array<string, array{string, ?string}> */
    public static function batasWaktu(): array
    {
        return [
            'batas akhir' => ['Batas akhir: 31 Desember 2026', '2026-12-31'],
            'deadline angka' => ['deadline 31/12/2026', '2026-12-31'],
            'ditutup singkatan' => ['ditutup 5 Jan 2027', '2027-01-05'],
            'closing date inggris' => ['Closing date: December 31, 2026', '2026-12-31'],
            'paling lambat des' => ['paling lambat 31 Des 2026', '2026-12-31'],
            'tanpa kata kunci' => ['31 Desember 2026', null],
        ];
    }

    #[DataProvider('batasWaktu')]
    public function test_batas_waktu(string $text, ?string $expected): void
    {
        $this->assertSame($expected, $this->facts($text)['deadline']);
    }
}
