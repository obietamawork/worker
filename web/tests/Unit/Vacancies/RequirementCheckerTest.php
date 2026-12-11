<?php

namespace Tests\Unit\Vacancies;

use App\Vacancies\Checking\OwnerFacts;
use App\Vacancies\Checking\RequirementChecker;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RequirementCheckerTest extends TestCase
{
    private function owner(?float $ipk = 3.4, ?int $year = 2025): OwnerFacts
    {
        return new OwnerFacts($ipk, $year, 'Teknik Informatika', CarbonImmutable::parse('2003-06-11'));
    }

    /** @return array{key: string, label: string, result: string, detail: string} */
    private function only(array $facts, ?OwnerFacts $owner = null): array
    {
        $results = (new RequirementChecker)->check($facts, $owner ?? $this->owner(), CarbonImmutable::parse('2026-12-11'));
        $this->assertCount(1, $results);

        return $results[0];
    }

    public function test_ipk(): void
    {
        $ok = $this->only(['ipk_min' => 3.0]);
        $this->assertSame(['key' => 'ipk', 'label' => 'IPK', 'result' => 'memenuhi', 'detail' => 'Minimal 3,00 · IPK Anda 3,40'], $ok);
        $this->assertSame('tidak', $this->only(['ipk_min' => 3.5])['result']);
        $this->assertSame('cek', $this->only(['ipk_min' => 3.0], $this->owner(ipk: null))['result']);
    }

    public function test_usia(): void
    {
        $ok = $this->only(['age_max' => 25]);
        $this->assertSame('memenuhi', $ok['result']);
        $this->assertSame('Maksimal 25 tahun · usia Anda 23 tahun', $ok['detail']);
        $this->assertSame('tidak', $this->only(['age_max' => 22])['result']);
    }

    public function test_pengalaman(): void
    {
        $this->assertSame('memenuhi', $this->only(['experience_min' => 0])['result']);
        $cek = $this->only(['experience_min' => 2]);
        $this->assertSame('cek', $cek['result']);
        $this->assertSame('Minimal 2 tahun · freelance mungkin dihitung, cek iklannya', $cek['detail']);
    }

    public function test_tahun_lulus(): void
    {
        $ok = $this->only(['grad_years' => [2025, 2026]]);
        $this->assertSame('memenuhi', $ok['result']);
        $this->assertSame('Lulusan 2025-2026 · Anda lulus 2025', $ok['detail']);
        $this->assertSame('tidak', $this->only(['grad_years' => [2026, 2026]])['result']);
        $this->assertSame('cek', $this->only(['grad_years' => [2025, 2026]], $this->owner(year: null))['result']);
    }

    public function test_tahun_lulus_batas_terbuka(): void
    {
        $up = $this->only(['grad_years' => [2023, 9999]]);
        $this->assertSame('memenuhi', $up['result']);
        $this->assertSame('Lulusan 2023 ke atas · Anda lulus 2025', $up['detail']);

        $down = $this->only(['grad_years' => [1900, 2020]]);
        $this->assertSame('tidak', $down['result']);
        $this->assertSame('Lulusan 2020 ke bawah · Anda lulus 2025', $down['detail']);
    }

    public function test_jurusan_ai_tidak_memenuhi(): void
    {
        $check = $this->only(['majors' => 'S1 Teknik Elektro', 'major_ai' => ['verdict' => 'tidak', 'quote' => 'S1 Teknik Elektro', 'reason' => 'Iklan meminta Teknik Elektro.']]);

        $this->assertSame(['key' => 'jurusan', 'label' => 'Jurusan', 'result' => 'tidak', 'detail' => 'S1 Teknik Elektro · AI: Iklan meminta Teknik Elektro.'], $check);
    }

    public function test_jurusan_ai_ya_dan_ragu(): void
    {
        $this->assertSame('memenuhi', $this->only(['majors' => 'S1 Teknik', 'major_ai' => ['verdict' => 'ya', 'quote' => 'S1 Teknik', 'reason' => 'Informatika termasuk teknik.']])['result']);

        $ragu = $this->only(['majors' => 'S1 Teknik', 'major_ai' => ['verdict' => 'ragu', 'quote' => null, 'reason' => '']]);
        $this->assertSame(['cek', 'S1 Teknik · AI'], [$ragu['result'], $ragu['detail']]);
    }

    public function test_jurusan_aturan_memenuhi_menang_atas_ai(): void
    {
        $check = $this->only(['majors' => 'S1 Informatika', 'major_ai' => ['verdict' => 'tidak', 'quote' => 'S1 Informatika', 'reason' => 'Keliru.']]);

        $this->assertSame(['memenuhi', 'S1 Informatika'], [$check['result'], $check['detail']]);
    }

    public function test_jurusan_hanya_dari_ai(): void
    {
        $check = $this->only(['majors' => null, 'major_ai' => ['verdict' => 'tidak', 'quote' => 'Bachelor of Accounting', 'reason' => 'Akuntansi.']]);

        $this->assertSame(['tidak', 'Bachelor of Accounting · AI: Akuntansi.'], [$check['result'], $check['detail']]);
    }

    public function test_jurusan_ai_ragu_tanpa_kutipan_tidak_tampil(): void
    {
        $results = (new RequirementChecker)->check(
            ['major_ai' => ['verdict' => 'ragu', 'quote' => null, 'reason' => 'Iklan tidak menyebut jurusan.']],
            $this->owner(),
            CarbonImmutable::parse('2026-12-11'),
        );

        $this->assertSame([], $results);
    }

    public function test_jurusan_tidak_pernah_tidak_memenuhi(): void
    {
        $ok = $this->only(['majors' => 'S1 Teknik Informatika atau Sistem Informasi']);
        $this->assertSame('memenuhi', $ok['result']);
        $this->assertSame('S1 Teknik Informatika atau Sistem Informasi', $ok['detail']);
        $this->assertSame('cek', $this->only(['majors' => 'S1 Akuntansi atau Manajemen'])['result']);
    }

    public function test_urutan_dan_syarat_yang_tidak_disebut(): void
    {
        $checker = new RequirementChecker;
        $today = CarbonImmutable::parse('2026-12-11');

        $this->assertSame([], $checker->check([], $this->owner(), $today));
        $this->assertSame([], $checker->check(['ipk_min' => null, 'majors' => null, 'bond' => 'ikatan dinas'], $this->owner(), $today));

        $all = $checker->check(['majors' => 'S1 Informatika', 'grad_years' => [2025, 2025], 'experience_min' => 0, 'age_max' => 30, 'ipk_min' => 3.0], $this->owner(), $today);
        $this->assertSame(['ipk', 'usia', 'pengalaman', 'tahun_lulus', 'jurusan'], array_column($all, 'key'));
        $this->assertSame(['IPK', 'Usia', 'Pengalaman', 'Tahun lulus', 'Jurusan'], array_column($all, 'label'));
    }

    public function test_gagal_bila_ada_yang_tidak_memenuhi(): void
    {
        $checker = new RequirementChecker;
        $today = CarbonImmutable::parse('2026-12-11');

        $this->assertTrue($checker->failed($checker->check(['ipk_min' => 3.5, 'experience_min' => 2], $this->owner(), $today)));
        $this->assertFalse($checker->failed($checker->check(['ipk_min' => 3.0, 'experience_min' => 2], $this->owner(), $today)));
    }
}
