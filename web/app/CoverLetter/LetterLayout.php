<?php

namespace App\CoverLetter;

/**
 * Mengubah teks surat (hasil builder, mungkin sudah diedit) menjadi blok untuk PDF.
 *
 * - Baris "Label : nilai" yang berurutan menjadi tabel dua kolom (data diri, Lampiran/Perihal).
 * - Baris lain menjadi paragraf; baris baru tunggal di dalam paragraf dipertahankan.
 * - Lebih dari satu baris kosong berturut-turut menjadi ruang kosong (misalnya ruang tanda tangan).
 */
final class LetterLayout
{
    /** Spasi sebelum titik dua wajib, supaya kalimat seperti "otomatis: X" tidak dianggap label. */
    private const LABEL_LINE = '/^(.{1,30}?)\s+:\s+(.*)$/u';

    /**
     * @return list<array{type: 'table', rows: list<array{string, string}>}|array{type: 'para', lines: list<string>}|array{type: 'gap', lines: int}>
     */
    public static function blocks(string $text): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($text, "\n\r")));
        $blocks = [];
        $chunk = [];
        $blank = 0;

        foreach ($lines as $line) {
            $line = rtrim($line);

            if ($line === '') {
                $blank++;

                continue;
            }

            if ($blank > 0 && $chunk !== []) {
                array_push($blocks, ...self::chunkBlocks($chunk));
                $chunk = [];

                if ($blank > 1) {
                    $blocks[] = ['type' => 'gap', 'lines' => $blank - 1];
                }
            }

            $blank = 0;
            $chunk[] = $line;
        }

        if ($chunk !== []) {
            array_push($blocks, ...self::chunkBlocks($chunk));
        }

        return $blocks;
    }

    /**
     * Satu kelompok baris tanpa baris kosong: dipecah menjadi tabel dan paragraf berurutan.
     *
     * @param  list<string>  $lines
     */
    private static function chunkBlocks(array $lines): array
    {
        $blocks = [];

        foreach ($lines as $line) {
            $isLabel = preg_match(self::LABEL_LINE, $line, $m) === 1;
            $type = $isLabel ? 'table' : 'para';
            $last = array_key_last($blocks);

            if ($last === null || $blocks[$last]['type'] !== $type) {
                $blocks[] = $isLabel ? ['type' => 'table', 'rows' => []] : ['type' => 'para', 'lines' => []];
                $last = array_key_last($blocks);
            }

            if ($isLabel) {
                $blocks[$last]['rows'][] = [trim($m[1]), trim($m[2])];
            } else {
                $blocks[$last]['lines'][] = $line;
            }
        }

        return $blocks;
    }
}
