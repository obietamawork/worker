<?php

namespace App\Vacancies\Analysis;

use App\Vacancies\Reading\VacancyFacts;

/**
 * Program tidak percaya jawaban AI begitu saja (rancangan Plan 5 4.4): kutipan harus ada di iklan, angka harus
 * tertulis di iklan dan masuk rentang wajar, putusan dan kategori harus dari daftar. Yang tidak lolos dibuang.
 */
final class AnalysisValidator
{
    private const QUOTE_MIN = 3;

    private const QUOTE_MAX = 300;

    /** Kutipan perusahaan yang lebih panjang hampir selalu ikut memuat tugas posisi; lebih baik kosong daripada salah. */
    private const COMPANY_FACT_MAX = 200;

    private const FLAGS_MAX = 5;

    private const FRESH = '/fresh\s*grad|lulusan\s+baru|tanpa\s+pengalaman|no\s+(?:prior\s+)?experience|tidak\s+(?:harus|wajib|perlu)\s+berpengalaman|\b0\s*(?:tahun|years?)\b/iu';

    /** Kalimat rekrutmen ("is seeking", "mencari seorang") menandai kutipan tentang posisi, bukan tentang perusahaan. */
    private const HIRING = '/\b(?:is|are)\s+(?:seeking|looking\s+for|hiring)\b|\bseeks?\s+(?:an?|the)\b|\bwe\s+(?:are\s+)?(?:seeking|looking|hiring)\b|\bto\s+join\s+(?:our|the)\b|\bmencari\s+(?:seorang|kandidat|calon|talenta|tenaga)\b|\bmembuka\s+lowongan\b|\bmembutuhkan\s+(?:seorang|kandidat|tenaga)\b|\bdibutuhkan\b|\bbergabung\s+(?:dengan|bersama)\s+(?:kami|tim)\b/iu';

    private const SENTENCE_REJECT = '/[{}]|https?:\/\/|www\./iu';

    private string $ad = '';

    private string $adKey = '';

    /**
     * @param  array<string, mixed>  $raw  jawaban AI sesuai AnalysisSchema
     * @return array{location: ?string, salary: ?string, deadline: ?string, ipk_min: ?float, age_max: ?int, experience_min: ?int, grad_years: ?array{0: int, 1: int}, major: array{verdict: string, quote: ?string, reason: string}, scam: list<array{flag: string, quote: string}>, role: string, score: ?int, score_reason: string, company_fact: ?string, sentence_id: ?string, sentence_en: ?string}
     */
    public function clean(array $raw, string $adText): array
    {
        $this->ad = $adText;
        $this->adKey = $this->key($adText);

        $companyFact = $this->quote($raw['fakta_perusahaan'] ?? null);
        if ($companyFact !== null && (mb_strlen($companyFact) > self::COMPANY_FACT_MAX || preg_match(self::HIRING, $companyFact))) {
            $companyFact = null;
        }

        return [
            'location' => $this->quote($raw['lokasi'] ?? null),
            'salary' => $this->quote($raw['gaji'] ?? null),
            'deadline' => $this->deadline($raw['batas_waktu'] ?? null, $raw['batas_waktu_kutipan'] ?? null),
            'ipk_min' => $this->ipk($raw['ipk_min'] ?? null),
            'age_max' => $this->written($this->integer($raw['usia_maks'] ?? null, 17, 60)),
            'experience_min' => $this->experience($raw['pengalaman_min_tahun'] ?? null),
            'grad_years' => $this->gradYears($raw['lulus_dari'] ?? null, $raw['lulus_sampai'] ?? null),
            'major' => $this->major($raw),
            'scam' => $this->scam($raw['tanda_penipuan'] ?? null),
            'role' => in_array($raw['kategori_peran'] ?? null, AnalysisSchema::ROLES, true) ? $raw['kategori_peran'] : 'Lainnya',
            'score' => is_numeric($raw['skor'] ?? null) ? max(0, min(100, (int) round((float) $raw['skor']))) : null,
            'score_reason' => $this->text($raw['alasan_skor'] ?? null, 300),
            'company_fact' => $companyFact,
            'sentence_id' => $companyFact === null ? null : $this->sentence($raw['kalimat_id'] ?? null),
            'sentence_en' => $companyFact === null ? null : $this->sentence($raw['kalimat_en'] ?? null),
        ];
    }

    /** Kutipan yang benar-benar ada di iklan (spasi dan huruf besar/kecil diabaikan), atau null. */
    private function quote(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $collapsed = $this->collapse($value);
        foreach (array_unique([$collapsed, trim($collapsed, " \"'“”‘’.,;:")]) as $candidate) {
            if (mb_strlen($candidate) >= self::QUOTE_MIN && str_contains($this->adKey, mb_strtolower($candidate))) {
                return mb_substr($candidate, 0, self::QUOTE_MAX);
            }
        }

        return null;
    }

    private function deadline(mixed $date, mixed $quote): ?string
    {
        if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        $quote = $this->quote($quote);

        return $quote !== null && preg_match('/(?<!\d)0?'.(int) $m[3].'(?!\d)/', $quote) ? $date : null;
    }

    private function ipk(mixed $value): ?float
    {
        if (! is_numeric($value) || (float) $value < 2.0 || (float) $value > 4.0) {
            return null;
        }

        $value = round((float) $value, 2);
        foreach ([2, 1] as $decimals) {
            foreach (['.', ','] as $separator) {
                if ($this->numberWritten(number_format($value, $decimals, $separator, ''))) {
                    return $value;
                }
            }
        }

        return null;
    }

    private function experience(mixed $value): ?int
    {
        $years = $this->integer($value, 0, 30);

        return match (true) {
            $years === null => null,
            $years === 0 => preg_match(self::FRESH, $this->ad) ? 0 : null,
            default => $this->written($years),
        };
    }

    /** @return ?array{0: int, 1: int} */
    private function gradYears(mixed $from, mixed $to): ?array
    {
        [$from, $to] = [$this->integer($from, 1990, 2100), $this->integer($to, 1990, 2100)];
        if (($from !== null && $this->written($from) === null) || ($to !== null && $this->written($to) === null)) {
            return null;
        }

        return match (true) {
            $from === null && $to === null => null,
            $from === null => [VacancyFacts::YEAR_OPEN_START, $to],
            $to === null => [$from, VacancyFacts::YEAR_OPEN_END],
            $from > $to => null,
            default => [$from, $to],
        };
    }

    /** @return array{verdict: string, quote: ?string, reason: string} */
    private function major(array $raw): array
    {
        $verdict = in_array($raw['jurusan_cocok'] ?? null, ['ya', 'tidak', 'ragu'], true) ? $raw['jurusan_cocok'] : 'ragu';
        $quote = $this->quote($raw['jurusan_diminta'] ?? null);

        return [
            // "Tidak memenuhi" memindah lowongan ke tab lain, jadi harus bisa ditunjukkan di iklan.
            'verdict' => $verdict === 'tidak' && $quote === null ? 'ragu' : $verdict,
            'quote' => $quote,
            'reason' => $this->text($raw['jurusan_alasan'] ?? null, 200),
        ];
    }

    /** @return list<array{flag: string, quote: string}> */
    private function scam(mixed $items): array
    {
        $flags = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $flag = is_array($item) ? $this->text($item['tanda'] ?? null, 120) : '';
            $quote = is_array($item) ? $this->quote($item['kutipan'] ?? null) : null;
            if ($flag !== '' && $quote !== null) {
                $flags[] = ['flag' => $flag, 'quote' => $quote];
            }
            if (count($flags) >= self::FLAGS_MAX) {
                break;
            }
        }

        return $flags;
    }

    private function sentence(mixed $value): ?string
    {
        $text = is_string($value) ? $this->collapse($value) : '';

        return $text === '' || mb_strlen($text) > 400 || preg_match(self::SENTENCE_REJECT, $text) ? null : $text;
    }

    private function integer(mixed $value, int $min, int $max): ?int
    {
        if (! is_numeric($value) || (float) $value != (int) $value) {
            return null;
        }

        return (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
    }

    /** Angka hanya diterima kalau tertulis di iklan. */
    private function written(?int $value): ?int
    {
        return $value !== null && $this->numberWritten((string) $value) ? $value : null;
    }

    private function numberWritten(string $number): bool
    {
        return preg_match('/(?<![\d.,])'.preg_quote($number, '/').'(?!\d)/u', $this->ad) === 1;
    }

    private function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr($this->collapse($value), 0, $max) : '';
    }

    private function collapse(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function key(string $text): string
    {
        return mb_strtolower($this->collapse($text));
    }
}
