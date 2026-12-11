<?php

namespace App\Vacancies\Reading;

/**
 * Aturan sederhana (tanpa AI) untuk fakta yang sering ada di iklan lowongan Indonesia (rancangan Plan 4 5.5):
 * IPK, usia, pengalaman, tahun lulus, jurusan, ikatan dinas, penahanan ijazah, gaji, dan batas waktu.
 */
final class VacancyFacts
{
    /** Batas terbuka rentang tahun lulus: [2023, YEAR_OPEN_END] = "2023 ke atas", [YEAR_OPEN_START, 2020] = "2020 ke bawah". */
    public const YEAR_OPEN_END = 9999;

    public const YEAR_OPEN_START = 1900;

    private const SENTENCE_MAX = 300;

    /** Jarak terjauh (karakter) antara kata kunci batas waktu dan tanggalnya. */
    private const DEADLINE_WINDOW = 40;

    private const DEADLINE_KEYWORDS = 'batas\s+(?:akhir|waktu)(?:\s+pendaftaran|\s+lamaran)?|deadline|ditutup|closing\s+date|closes?\s+on|paling\s+lambat|berlaku\s+(?:hingga|sampai)|apply\s+before|valid\s+until|pendaftaran\s+(?:sampai|hingga)';

    private const MONTHS = [
        'januari' => 1, 'january' => 1, 'jan' => 1,
        'februari' => 2, 'february' => 2, 'feb' => 2, 'pebruari' => 2,
        'maret' => 3, 'march' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'june' => 6, 'jun' => 6,
        'juli' => 7, 'july' => 7, 'jul' => 7,
        'agustus' => 8, 'august' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nopember' => 11, 'nov' => 11,
        'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
    ];

    /**
     * @return array{ipk_min: ?float, age_max: ?int, experience_min: ?int, grad_years: ?array{0: int, 1: int}, majors: ?string, bond: ?string, diploma_hold: ?string, salary: ?string, deadline: ?string}
     */
    public function extract(string $text): array
    {
        return [
            'ipk_min' => $this->ipk($text),
            'age_max' => $this->age($text),
            'experience_min' => $this->experience($text),
            'grad_years' => $this->gradYears($text),
            'majors' => $this->sentence($text, '/jurusan|program\s+studi|\bprodi\b|bidang\s+studi|\bmajor(?:ing)?\s+in\b|degree\s+in\b/iu')
                ?? $this->sentence($text, '/\b(?:S-?1|S-?2|D-?3|D-?4|Sarjana|Diploma|Bachelor\'?s?)\b/u'),
            'bond' => $this->sentence($text, '/ikatan\s+dinas|ikatan\s+kerja|kontrak\s+ikatan|service\s+bond|bond(?:ing)?\s+(?:period|agreement|contract)|\bbond\b'
                .'|(?:denda|penalty|penalti)[^\n]{0,60}?(?:kontrak|contract|resign|mengundurkan)|(?:kontrak|contract|resign|mengundurkan)[^\n]{0,60}?(?:denda|penalty|penalti)/iu'),
            'diploma_hold' => $this->sentence($text, '/ijazah[^.\n]{0,40}(?:ditahan|disimpan|dititipkan|sebagai\s+jaminan)|(?:penahanan|penyerahan|jaminan|menyerahkan|menitipkan)\s+ijazah|(?:hold|retain)[^.\n]{0,30}(?:diploma|certificate)|(?:diploma|certificate)[^.\n]{0,30}(?:held|retained)/iu'),
            'salary' => $this->salary($text),
            'deadline' => $this->deadline($text),
        ];
    }

    private function ipk(string $text): ?float
    {
        if (! preg_match('/\b(?:IPK|GPA)\b[^0-9\n]{0,20}?([0-4][.,]\d{1,2})\b/iu', $text, $m)) {
            return null;
        }

        $value = (float) str_replace(',', '.', $m[1]);

        return $value >= 2.0 && $value <= 4.0 ? $value : null;
    }

    private function age(string $text): ?int
    {
        $patterns = [
            // usia 18 - 25 tahun
            '/(?:usia|umur|\bage\b)\s*:?\s*\d{2}\s*(?:-|–|s\.?\s*d\.?|sampai|hingga|to)\s*(\d{2})\s*(?:tahun|thn|th\b|years?)/iu',
            // usia maks. 25 / max. age 25
            '/(?:usia|umur|\bage\b)\s*:?\s*(?:maks(?:imal|imum)?\.?|max(?:imal|imum)?\.?|<=|≤|tidak\s+lebih\s+dari)\s*(\d{2})\b/iu',
            '/\bmax(?:imum)?\.?\s*age\s*:?\s*(?:of\s*)?(\d{2})\b/iu',
            // maksimal 27 tahun
            '/\b(?:maks(?:imal|imum)?\.?|max(?:imum)?\.?)\s*(\d{2})\s*(?:tahun|thn|th\b|years?\s*old)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $age = (int) $m[1];
                if ($age >= 17 && $age <= 65) {
                    return $age;
                }
            }
        }

        return null;
    }

    private function experience(string $text): ?int
    {
        $patterns = [
            '/pengalaman\s*(?:kerja\s*)?(?:di\s+bidang\s+\S+\s*)?(?:min(?:imal|imum)?\.?|setidaknya|sekurang-kurangnya)?\s*(\d{1,2})\s*\+?\s*(?:tahun|thn|th\b)/iu',
            '/(?:min(?:imal|imum)?\.?|setidaknya|sekurang-kurangnya)\s*(\d{1,2})\s*\+?\s*(?:tahun|thn|th\b)\s*(?:\S+\s+){0,3}?(?:ber)?pengalaman/iu',
            '/(\d{1,2})\s*(?:-|–)\s*\d{1,2}\s*(?:tahun|thn)\s*(?:\S+\s+){0,2}?(?:ber)?pengalaman/iu',
            '/(\d{1,2})\s*\+?\s*(?:years?|yrs?)\s*(?:of\s+)?(?:\S+\s+){0,3}?experience/iu',
        ];

        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches)) {
                foreach ($matches[1] as $years) {
                    if ((int) $years <= 30) {
                        $found[] = (int) $years;
                    }
                }
            }
        }

        if ($found !== []) {
            return min($found);
        }

        return preg_match('/fresh\s*-?\s*grad(?:uate)?s?|lulusan\s+baru|tanpa\s+pengalaman|no\s+(?:prior\s+|work\s+)?experience/iu', $text) ? 0 : null;
    }

    /** @return ?array{0: int, 1: int} */
    private function gradYears(string $text): ?array
    {
        $pattern = '/(?:lulus(?:an)?|graduated?|angkatan)\b[^\n.]{0,25}?\b((?:19|20)\d{2})\b(?:\s*(?:-|–|\/|,|s\.?\s*d\.?|sampai|hingga|or|atau|and|dan|to)\s*((?:19|20)\d{2})\b)?/iu';
        if (! preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $years = array_map('intval', array_filter([$m[1][0], ($m[2][1] ?? -1) >= 0 ? $m[2][0] : null]));
        sort($years);
        if (count($years) === 2) {
            return [$years[0], $years[1]];
        }

        // Satu tahun dengan batas terbuka ("2023 ke atas", "minimal lulusan 2022") bukan satu tahun saja.
        $year = $years[0];
        [$match, $start] = $m[0];
        $after = mb_strcut($text, $start + strlen($match), 30);
        $before = mb_strcut($text, max(0, $start - 30), min(30, $start)).$match;
        if (preg_match('/^\s*(?:ke\s*atas|or\s+(?:later|after|newer)|and\s+(?:above|later|after)|onwards?)/iu', $after)
            || preg_match('/\b(?:minimal|min\.|at\s+least)\s+(?:lulus(?:an)?|graduated?|angkatan)/iu', $before)) {
            return [$year, self::YEAR_OPEN_END];
        }
        if (preg_match('/^\s*(?:ke\s*bawah|or\s+(?:earlier|before|older))/iu', $after)
            || preg_match('/\b(?:maksimal|maks\.|max\.?|paling\s+lambat)\s+(?:lulus(?:an)?|graduated?|angkatan)/iu', $before)) {
            return [self::YEAR_OPEN_START, $year];
        }

        return [$year, $year];
    }

    private function salary(string $text): ?string
    {
        $amount = '(?:Rp\.?|IDR)\s*(\d[\d.,]*)\s*(jt|juta)?';
        $pattern = '/(?:gaji|salary|upah|take\s+home\s+pay|\bTHP\b|kompensasi)[^\n\d]{0,30}?'.$amount
            .'(?:\s*(?:-|–|s\.?\s*d\.?|sampai|hingga|to)\s*(?:Rp\.?|IDR)?\s*(\d[\d.,]*)\s*(jt|juta)?)?/iu';

        if (! preg_match($pattern, $text, $m)) {
            return null;
        }

        $min = $this->amount($m[1], ($m[2] ?? '') !== '' || ($m[4] ?? '') !== '');
        $max = isset($m[3]) && $m[3] !== '' ? $this->amount($m[3], ($m[4] ?? '') !== '') : null;

        if ($min === null) {
            return null;
        }

        $format = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');

        return $max !== null && $max > $min ? $format($min).' - '.$format($max) : $format($min);
    }

    private function amount(string $raw, bool $millions): ?int
    {
        $raw = rtrim($raw, '.,');
        if ($millions) {
            $value = (float) str_replace(',', '.', $raw) * 1_000_000;
        } else {
            // Sen di belakang ("4.500.000,00", "8,000,000.00") dibuang dulu; pemisah ribuan selalu tiga angka.
            $value = (float) preg_replace('/\D/', '', preg_replace('/[.,]\d{1,2}$/', '', $raw) ?? $raw);
        }

        return $value >= 100_000 ? (int) round($value) : null;
    }

    private function deadline(string $text): ?string
    {
        if (! preg_match_all('/(?:'.self::DEADLINE_KEYWORDS.')/iu', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        foreach ($matches[0] as [$keyword, $offset]) {
            $after = substr($text, $offset + strlen($keyword), self::DEADLINE_WINDOW + 30);
            $date = $this->firstDate($after);
            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    /** Tanggal pertama yang dimulai paling jauh DEADLINE_WINDOW karakter dari awal teks, sebagai Y-m-d. */
    private function firstDate(string $text): ?string
    {
        $month = implode('|', array_map(fn ($name) => preg_quote($name, '/'), array_keys(self::MONTHS)));
        $patterns = [
            'dmy-name' => '/\b(\d{1,2})\s+('.$month.')\.?,?\s+(\d{4})\b/iu',
            'mdy-name' => '/\b('.$month.')\.?\s+(\d{1,2}),?\s+(\d{4})\b/iu',
            'dmy-num' => '/\b(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})\b/u',
            'ymd' => '/\b(\d{4})-(\d{2})-(\d{2})\b/u',
        ];

        $best = null;
        foreach ($patterns as $kind => $pattern) {
            if (! preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $start = mb_strlen(substr($text, 0, $m[0][1]));
            if ($start > self::DEADLINE_WINDOW || ($best !== null && $start >= $best[0])) {
                continue;
            }

            [$day, $monthNumber, $year] = match ($kind) {
                'dmy-name' => [(int) $m[1][0], self::MONTHS[strtolower($m[2][0])], (int) $m[3][0]],
                'mdy-name' => [(int) $m[2][0], self::MONTHS[strtolower($m[1][0])], (int) $m[3][0]],
                'dmy-num' => [(int) $m[1][0], (int) $m[2][0], (int) $m[3][0]],
                'ymd' => [(int) $m[3][0], (int) $m[2][0], (int) $m[1][0]],
            };

            if (checkdate($monthNumber, $day, $year)) {
                $best = [$start, sprintf('%04d-%02d-%02d', $year, $monthNumber, $day)];
            }
        }

        return $best[1] ?? null;
    }

    /** Kalimat (atau baris) pertama yang cocok dengan pola, paling panjang SENTENCE_MAX karakter. */
    private function sentence(string $text, string $pattern): ?string
    {
        foreach (preg_split('/\n+/u', $text) ?: [] as $line) {
            if (! preg_match($pattern, $line)) {
                continue;
            }
            foreach (preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', $line) ?: [$line] as $sentence) {
                if (preg_match($pattern, $sentence)) {
                    return mb_substr(trim($sentence), 0, self::SENTENCE_MAX);
                }
            }

            return mb_substr(trim($line), 0, self::SENTENCE_MAX);
        }

        return null;
    }
}
