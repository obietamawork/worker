<?php

namespace App\CoverLetter;

/**
 * Pemeriksaan teks sebelum menjadi PDF.
 *
 * PDF memakai font Times bawaan PDF (supaya surat muat satu halaman), yang hanya mengenal
 * karakter Windows-1252. Karakter lain tampil sebagai "?" di PDF, jadi pemilik perlu diberi tahu.
 */
final class PdfText
{
    /** Karakter tak terlihat yang sering ikut tersalin dari situs atau LinkedIn. */
    private const INVISIBLE = ["\u{200B}", "\u{200C}", "\u{200D}", "\u{2060}", "\u{FEFF}"];

    public static function stripInvisible(string $text): string
    {
        return str_replace(self::INVISIBLE, '', $text);
    }

    /**
     * Karakter yang tidak bisa tampil di PDF, tanpa duplikat, sesuai urutan kemunculan.
     *
     * @return list<string>
     */
    public static function unsupported(string $text): array
    {
        $found = [];

        foreach (mb_str_split(self::stripInvisible($text)) as $char) {
            if (strlen($char) === 1 || isset($found[$char])) {
                continue;
            }

            if (mb_convert_encoding($char, 'Windows-1252', 'UTF-8') === '?') {
                $found[$char] = true;
            }
        }

        return array_keys($found);
    }
}
