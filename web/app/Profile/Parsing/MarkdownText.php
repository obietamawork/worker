<?php

namespace App\Profile\Parsing;

/**
 * Potongan kecil untuk membaca markdown dokumen profil.
 */
final class MarkdownText
{
    /**
     * Akhir baris menjadi LF, dan BOM UTF-8 di awal file dibuang. Notepad ("UTF-8 with BOM")
     * dan PowerShell 5.1 menulis BOM, yang membuat baris pertama tidak cocok dengan polanya.
     */
    public static function normalize(string $markdown): string
    {
        if (str_starts_with($markdown, "\u{FEFF}")) {
            $markdown = substr($markdown, strlen("\u{FEFF}"));
        }

        return str_replace(["\r\n", "\r"], "\n", $markdown);
    }

    /**
     * Isi bagian di bawah judul yang cocok dengan $headingPattern, sampai judul berikutnya
     * dengan tingkat yang sama atau lebih tinggi. Null kalau judulnya tidak ada.
     */
    public static function section(string $markdown, string $headingPattern, int $level): ?string
    {
        $hashes = str_repeat('#', $level);

        if (! preg_match('/^'.$hashes.' '.$headingPattern.'.*$/mu', $markdown, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $start = $m[0][1] + strlen($m[0][0]);
        $rest = substr($markdown, $start);

        if (preg_match('/^#{1,'.$level.'} /m', $rest, $next, PREG_OFFSET_CAPTURE)) {
            $rest = substr($rest, 0, $next[0][1]);
        }

        return $rest;
    }

    /**
     * Isi blok kode (```) pertama di dalam teks, atau null.
     */
    public static function firstCodeBlock(string $text): ?string
    {
        if (! preg_match('/^```[^\n]*\n(.*?)\n```\s*$/msu', $text, $m)) {
            return null;
        }

        return rtrim($m[1]);
    }

    /**
     * Isi blok kode pertama setelah penanda, misalnya **ID:**.
     */
    public static function codeBlockAfter(string $text, string $marker): ?string
    {
        $pos = strpos($text, $marker);

        return $pos === false ? null : self::firstCodeBlock(substr($text, $pos + strlen($marker)));
    }

    /**
     * Nilai kolom kedua dari baris tabel "| Label | Nilai |".
     */
    public static function tableValue(string $markdown, string $label): ?string
    {
        if (! preg_match('/^\|\s*'.preg_quote($label, '/').'\s*\|(.*?)\|\s*$/mu', $markdown, $m)) {
            return null;
        }

        $value = self::cleanValue($m[1]);

        return $value === '' ? null : $value;
    }

    /**
     * Baris-baris data dari tabel markdown pertama di dalam teks (tanpa judul kolom dan garis pemisah).
     *
     * @return list<list<string>>
     */
    public static function tableRows(string $text): array
    {
        $rows = [];

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if (! str_starts_with($line, '|')) {
                if ($rows !== []) {
                    break;
                }

                continue;
            }

            $rows[] = array_map(self::cleanValue(...), explode('|', trim($line, '|')));
        }

        // Baris pertama judul kolom, baris kedua garis pemisah |---|.
        return array_values(array_filter(
            array_slice($rows, 1),
            fn (array $cells) => ! preg_match('/^:?-{3,}:?$/', $cells[0] ?? ''),
        ));
    }

    public static function cleanValue(string $value): string
    {
        $value = trim($value);

        if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
            $value = trim(substr($value, 1, -1));
        }

        return $value;
    }
}
