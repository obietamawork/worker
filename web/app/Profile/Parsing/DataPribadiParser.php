<?php

namespace App\Profile\Parsing;

use App\Profile\IndonesianDate;
use InvalidArgumentException;

/**
 * Membaca tempat/tanggal lahir, alamat, dan daftar lampiran dari DataPribadi.md.
 */
final class DataPribadiParser
{
    private const FILE = 'DataPribadi.md';

    /**
     * @return array{
     *     birth_place_date: string,
     *     birth_date: string,
     *     address: string,
     *     nik: ?string,
     *     attachments: list<array{name: string, available: bool, expires_on: ?string}>,
     * }
     */
    public function parse(string $markdown): array
    {
        $markdown = MarkdownText::normalize($markdown);
        $problems = [];

        $birthPlaceDate = MarkdownText::tableValue($markdown, 'Tempat, tanggal lahir');
        $birthDate = null;

        if ($birthPlaceDate === null) {
            $problems[] = self::FILE.': baris tabel "Tempat, tanggal lahir" tidak ditemukan atau kosong';
        } else {
            $datePart = str_contains($birthPlaceDate, ',')
                ? substr($birthPlaceDate, strrpos($birthPlaceDate, ',') + 1)
                : $birthPlaceDate;

            try {
                $birthDate = IndonesianDate::parse($datePart)->toDateString();
            } catch (InvalidArgumentException) {
                $problems[] = self::FILE.": tanggal lahir di \"Tempat, tanggal lahir\" tidak bisa dibaca: \"{$birthPlaceDate}\"";
            }
        }

        $address = MarkdownText::tableValue($markdown, 'Alamat lengkap');
        if ($address === null) {
            $problems[] = self::FILE.': baris tabel "Alamat lengkap" tidak ditemukan atau kosong';
        }

        $nik = $this->nik($markdown, $problems);
        $attachments = $this->attachments($markdown, $problems);

        if ($problems !== []) {
            throw new ProfileParseException($problems);
        }

        return [
            'birth_place_date' => $birthPlaceDate,
            'birth_date' => $birthDate,
            'address' => $address,
            'nik' => $nik,
            'attachments' => $attachments,
        ];
    }

    /**
     * NIK opsional: null kalau barisnya tidak ada, kosong, atau masih berupa penanda "ISI SENDIRI".
     *
     * @param  list<string>  $problems
     */
    private function nik(string $markdown, array &$problems): ?string
    {
        $value = MarkdownText::tableValue($markdown, 'NIK');

        if ($value === null || preg_match('/^ISI SENDIRI\b/iu', $value)) {
            return null;
        }

        $nik = (string) preg_replace('/\s+/u', '', $value);

        if (! preg_match('/^\d{16}$/', $nik)) {
            $problems[] = self::FILE.': NIK harus 16 angka';

            return null;
        }

        return $nik;
    }

    /**
     * @param  list<string>  $problems
     * @return list<array{name: string, available: bool, expires_on: ?string}>
     */
    private function attachments(string $markdown, array &$problems): array
    {
        $section = MarkdownText::section($markdown, 'Dokumen lampiran yang tersedia', 2);
        $rows = $section === null ? [] : MarkdownText::tableRows($section);

        if ($rows === []) {
            $problems[] = self::FILE.': tabel di bawah "## Dokumen lampiran yang tersedia" tidak ditemukan atau kosong';

            return [];
        }

        $attachments = [];

        foreach ($rows as $cells) {
            $name = $cells[0] ?? '';
            if ($name === '') {
                continue;
            }

            $note = $cells[2] ?? '';
            $expiresOn = null;

            if (preg_match('/Berlaku sampai:\s*(.+)$/iu', $note, $m)) {
                try {
                    $expiresOn = IndonesianDate::parse(rtrim(trim($m[1]), '.'))->toDateString();
                } catch (InvalidArgumentException) {
                    $problems[] = self::FILE.": tanggal \"Berlaku sampai\" untuk {$name} tidak bisa dibaca: \"{$m[1]}\"";
                }
            }

            $attachments[] = [
                'name' => $name,
                'available' => mb_strtolower($cells[1] ?? '') === 'ada',
                'expires_on' => $expiresOn,
            ];
        }

        return $attachments;
    }
}
