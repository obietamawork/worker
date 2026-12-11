<?php

namespace App\Vacancies\Checking;

use App\Vacancies\Reading\VacancyFacts;
use Carbon\CarbonImmutable;

/**
 * Mencocokkan syarat yang terbaca dari iklan dengan fakta pemilik (rancangan Plan 4 5.3, tabel).
 * Hasil: memenuhi, tidak, atau cek (perlu dicek sendiri). Syarat yang tidak disebut iklan tidak ditampilkan.
 * Jurusan memakai putusan AI (facts.major_ai, Plan 5) kecuali aturan sudah memastikan memenuhi.
 */
final class RequirementChecker
{
    public const MAJOR_OK = '/informatika|ilmu komputer|computer science|teknik komputer|sistem informasi|semua jurusan|all majors|any major/i';

    public const MEETS = 'memenuhi';

    public const FAILS = 'tidak';

    public const CHECK = 'cek';

    /**
     * @param  array<string, mixed>  $facts  hasil VacancyFacts::extract, bisa ditambah major_ai {verdict, quote, reason}
     * @return list<array{key: string, label: string, result: string, detail: string}>
     */
    public function check(array $facts, OwnerFacts $owner, CarbonImmutable $today): array
    {
        $results = [];

        if (is_numeric($facts['ipk_min'] ?? null)) {
            $min = (float) $facts['ipk_min'];
            $detail = 'Minimal '.$this->ipk($min);
            $results[] = $owner->ipk === null
                ? $this->result('ipk', 'IPK', self::CHECK, $detail.' · IPK Anda belum diisi di Bank Jawaban')
                : $this->result('ipk', 'IPK', round($owner->ipk, 2) >= round($min, 2) ? self::MEETS : self::FAILS, $detail.' · IPK Anda '.$this->ipk($owner->ipk));
        }

        if (is_numeric($facts['age_max'] ?? null)) {
            $max = (int) $facts['age_max'];
            $age = (int) floor($owner->birthDate->diffInYears($today));
            $results[] = $this->result('usia', 'Usia', $age <= $max ? self::MEETS : self::FAILS, "Maksimal {$max} tahun · usia Anda {$age} tahun");
        }

        if (is_numeric($facts['experience_min'] ?? null)) {
            $years = (int) $facts['experience_min'];
            $results[] = $years === 0
                ? $this->result('pengalaman', 'Pengalaman', self::MEETS, 'Lulusan baru diterima')
                : $this->result('pengalaman', 'Pengalaman', self::CHECK, "Minimal {$years} tahun · freelance mungkin dihitung, cek iklannya");
        }

        if (is_array($facts['grad_years'] ?? null) && count($facts['grad_years']) === 2) {
            [$from, $to] = array_map('intval', array_values($facts['grad_years']));
            $range = match (true) {
                $to >= VacancyFacts::YEAR_OPEN_END => "Lulusan {$from} ke atas",
                $from <= VacancyFacts::YEAR_OPEN_START => "Lulusan {$to} ke bawah",
                $from === $to => "Lulusan {$from}",
                default => "Lulusan {$from}-{$to}",
            };
            $results[] = $owner->graduationYear === null
                ? $this->result('tahun_lulus', 'Tahun lulus', self::CHECK, $range.' · tahun lulus Anda belum diisi di Bank Jawaban')
                : $this->result('tahun_lulus', 'Tahun lulus', $owner->graduationYear >= $from && $owner->graduationYear <= $to ? self::MEETS : self::FAILS, $range.' · Anda lulus '.$owner->graduationYear);
        }

        $major = $this->major($facts);
        if ($major !== null) {
            $results[] = $major;
        }

        return $results;
    }

    /** @return ?array{key: string, label: string, result: string, detail: string} */
    private function major(array $facts): ?array
    {
        $snippet = is_string($facts['majors'] ?? null) && trim($facts['majors']) !== '' ? trim($facts['majors']) : null;
        if ($snippet !== null && preg_match(self::MAJOR_OK, $snippet)) {
            return $this->result('jurusan', 'Jurusan', self::MEETS, $snippet);
        }

        $ai = is_array($facts['major_ai'] ?? null) ? $facts['major_ai'] : null;
        $quote = $ai !== null && is_string($ai['quote'] ?? null) && trim($ai['quote']) !== '' ? trim($ai['quote']) : $snippet;
        if ($ai !== null && $quote !== null) {
            $reason = trim((string) ($ai['reason'] ?? ''));
            $result = match ($ai['verdict'] ?? null) {
                'ya' => self::MEETS,
                'tidak' => self::FAILS,
                default => self::CHECK,
            };

            return $this->result('jurusan', 'Jurusan', $result, $quote.' · AI'.($reason !== '' ? ': '.$reason : ''));
        }

        return $snippet === null ? null : $this->result('jurusan', 'Jurusan', self::CHECK, $snippet);
    }

    /** @param list<array{result: string}> $results */
    public function failed(array $results): bool
    {
        return in_array(self::FAILS, array_column($results, 'result'), true);
    }

    /** @return array{key: string, label: string, result: string, detail: string} */
    private function result(string $key, string $label, string $result, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'result' => $result, 'detail' => $detail];
    }

    private function ipk(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }
}
