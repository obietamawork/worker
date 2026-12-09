<?php

namespace App\CoverLetter;

use App\Profile\Profile;
use Carbon\CarbonImmutable;

/**
 * Menyusun teks surat dari template CoverLetter.md dan isian form. Tanpa AI.
 *
 * Tidak menyentuh database, file, atau jam sistem: tanggal surat datang dari $today.
 * Urutan langkah di build() penting; lihat komentar tiap langkah.
 */
final class CoverLetterBuilder
{
    private const KNOWN_PLACEHOLDERS = [
        'tanggal', 'nama_perusahaan', 'posisi', 'alamat_perusahaan', 'penerima', 'sumber_lowongan',
        'lampiran', 'jumlah_lampiran', 'paragraf_peran', 'alasan_tertarik', 'ttl', 'alamat', 'ruang_tanda_tangan',
    ];

    private const FILENAME_PART_MAX = 50;

    public function __construct(private readonly RoleParagraphSelector $selector) {}

    public function build(CoverLetterInput $input, Profile $profile, CarbonImmutable $today): CoverLetterDraft
    {
        $format = $input->format;
        $isIndonesian = $format === LetterFormat::Indonesian;
        $source = $this->clean($input->source);
        $address = $this->clean($input->address);
        $reason = $this->clean($input->reason);
        $attachments = $isIndonesian ? array_values(array_filter(array_map('trim', $input->attachments))) : [];
        $warnings = [];

        $lines = explode("\n", $profile->template($format));

        // Langkah 2: kalimat pengganti saat sumber lowongan kosong. Dikerjakan pada template,
        // sebelum isian diisi, supaya titik di nama perusahaan ("Tbk.") tidak menggeser potongan.
        if ($isIndonesian && $source === null) {
            $lines = array_map(fn (string $line) => str_contains($line, '{sumber_lowongan}')
                ? $this->replaceFirstSentence($line, $profile->noSourceSentence())
                : $line, $lines);
        }

        // Langkah 3: tanpa lampiran, bagian lampiran hilang seluruhnya.
        if ($attachments === []) {
            $lines = array_filter($lines, fn (string $line) => ! str_starts_with($line, 'Lampiran')
                && ! str_ends_with(rtrim($line), 'lampirkan:')
                && trim($line) !== '{lampiran}');
        }

        // Langkah 4: baris isian opsional yang kosong dihapus.
        $lines = array_filter($lines, fn (string $line) => ! ($address === null && str_contains($line, '{alamat_perusahaan}'))
            && ! ($reason === null && str_contains($line, '{alasan_tertarik}')));

        $template = implode("\n", $lines);

        // Langkah 1: isian yang tidak dikenal dicari di template (teks dokumen), bukan di hasil akhir.
        preg_match_all('/\{([a-z_]+)\}/', $template, $found);
        foreach (array_unique($found[1]) as $name) {
            if (! in_array($name, self::KNOWN_PLACEHOLDERS, true)) {
                $warnings[] = "Isian tidak dikenal di template: {{$name}}";
            }
        }

        $paragraphCode = $input->paragraph ?? $this->selector->select($input->position, $input->adText);
        $paragraph = $profile->paragraph($paragraphCode, $format);
        if ($paragraphCode === RoleCode::R4 && $this->selector->isManagementTrainee($input->position, $input->adText)) {
            $paragraph .= ' '.$profile->mtSentence($format);
        }

        // Langkah 5: semua isian diisi dalam satu kali strtr, jadi input yang berisi "{posisi}" tidak ikut diganti.
        $text = strtr($template, [
            '{tanggal}' => $today->locale($format->value)->translatedFormat('j F Y'),
            '{nama_perusahaan}' => (string) $this->clean($input->company),
            '{posisi}' => (string) $this->clean($input->position),
            '{alamat_perusahaan}' => $address ?? '',
            '{penerima}' => $this->clean($input->recipient) ?? config('lamaran.default_recipient')[$format->value],
            '{sumber_lowongan}' => $source ?? '',
            '{lampiran}' => implode("\n", array_map(fn (string $name, int $i) => ($i + 1).'. '.$name, $attachments, array_keys($attachments))),
            '{jumlah_lampiran}' => (string) count($attachments),
            '{paragraf_peran}' => $paragraph,
            '{alasan_tertarik}' => $reason ?? '',
            '{ttl}' => $profile->birthPlaceDate(),
            '{alamat}' => $profile->address(),
        ]);

        // Langkah 6: rapatkan baris kosong berlebih.
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        // Langkah 7: ruang tanda tangan dibuat setelah perapatan, supaya tidak ikut dirapatkan.
        $text = str_replace('{ruang_tanda_tangan}', '', $text);

        if (in_array('SKCK', $attachments, true)) {
            $expiry = $profile->expiryOf('SKCK');
            if ($expiry !== null && $expiry->lessThan($today->startOfDay())) {
                $warnings[] = 'SKCK sudah kedaluwarsa (berlaku sampai '.$expiry->locale('id')->translatedFormat('j F Y').')';
            }
        }

        return new CoverLetterDraft(
            text: trim($text),
            paragraph: $paragraphCode,
            warnings: $warnings,
            filename: $this->filename($input),
        );
    }

    private function clean(?string $value): ?string
    {
        $value = trim(PdfText::stripInvisible((string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * Mengganti teks dari awal baris sampai titik pertama yang diikuti spasi.
     */
    private function replaceFirstSentence(string $line, string $sentence): string
    {
        $end = strpos($line, '. ');

        return $end === false ? $sentence : $sentence.substr($line, $end + 1);
    }

    private function filename(CoverLetterInput $input): string
    {
        [$prefix, $companyFallback, $positionFallback] = $input->format === LetterFormat::Indonesian
            ? ['Surat_Lamaran', 'Perusahaan', 'Posisi']
            : ['Cover_Letter', 'Company', 'Position'];

        return $prefix.'_'
            .$this->filenamePart($input->company, $companyFallback).'_'
            .$this->filenamePart($input->position, $positionFallback).'.pdf';
    }

    private function filenamePart(string $value, string $fallback): string
    {
        $part = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $value), '_');
        $part = trim(substr($part, 0, self::FILENAME_PART_MAX), '_');

        return $part === '' ? $fallback : $part;
    }
}
