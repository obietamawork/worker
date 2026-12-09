<?php

namespace App\Profile;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Membaca tanggal bahasa Indonesia yang ditulis bebas, misalnya "[09 mei 2028]" atau "23 Juli 2001".
 */
final class IndonesianDate
{
    private const MONTHS = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
        'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    public static function parse(string $text): CarbonImmutable
    {
        $clean = trim(preg_replace('/\s+/u', ' ', trim($text, " \t\n\r\0\x0B[]")));

        if (! preg_match('/^(\d{1,2}) (\p{L}+) (\d{4})$/u', $clean, $m)) {
            throw new InvalidArgumentException("Tanggal tidak bisa dibaca: \"{$text}\"");
        }

        $month = self::MONTHS[mb_strtolower($m[2])] ?? null;
        $day = (int) $m[1];
        $year = (int) $m[3];

        if ($month === null || ! checkdate($month, $day, $year)) {
            throw new InvalidArgumentException("Tanggal tidak bisa dibaca: \"{$text}\"");
        }

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
