<?php

namespace App\CoverLetter;

use App\Profile\Profile;
use Carbon\CarbonImmutable;

/**
 * Menyusun teks surat dan versi teks untuk kolom isian dari template CoverLetter.md dan isian form. Tanpa AI.
 *
 * Tidak menyentuh database, file, atau jam sistem: tanggal surat datang dari $today.
 * Urutan langkah di fill() penting; lihat komentar tiap langkah.
 */
final class CoverLetterBuilder
{
    private const KNOWN_PLACEHOLDERS = [
        'tanggal', 'nama_perusahaan', 'posisi', 'alamat_perusahaan', 'penerima', 'sumber_lowongan',
        'lampiran', 'jumlah_lampiran', 'paragraf_peran', 'alasan_tertarik', 'ttl', 'alamat', 'ruang_tanda_tangan',
    ];

    private const FILENAME_PART_MAX = 50;

    /** Peringatan untuk snapshot profil yang diimpor sebelum kalimat motivasi dan versi teks ada. */
    public const REIMPORT_WARNING = 'Impor ulang dokumen profil di Pengaturan untuk memakai kalimat motivasi dan versi teks.';

    public function __construct(
        private readonly RoleParagraphSelector $selector,
        private readonly MotivationSelector $motivationSelector,
    ) {}

    public function build(CoverLetterInput $input, Profile $profile, CarbonImmutable $today): CoverLetterDraft
    {
        $format = $input->format;
        $isIndonesian = $format === LetterFormat::Indonesian;
        $source = $this->clean($input->source);
        $address = $this->clean($input->address);
        $attachments = $isIndonesian ? array_values(array_filter(array_map('trim', $input->attachments))) : [];
        $warnings = [];

        $paragraphCode = $input->paragraph ?? $this->selector->select($input->position, $input->adText);
        $paragraph = $profile->paragraph($paragraphCode, $format);
        if ($paragraphCode === RoleCode::R4 && $this->selector->isManagementTrainee($input->position, $input->adText)) {
            $paragraph .= ' '.$profile->mtSentence($format);
        }

        // Alasan tertarik dari form, lalu kalimat motivasi, dalam satu paragraf.
        $hasAddons = $profile->hasLetterAddons();
        $motivationCode = null;
        if (! $hasAddons) {
            $warnings[] = self::REIMPORT_WARNING;
        } elseif (! $input->withoutMotivation) {
            $motivationCode = $input->motivation ?? $this->motivationSelector->select($input->position, $input->adText);
        }
        $motivation = $motivationCode === null ? null : $profile->motivation($motivationCode, $format);
        $reasonText = implode(' ', array_filter([$this->clean($input->reason), $motivation], fn (?string $part) => $part !== null));

        $values = [
            '{tanggal}' => $today->locale($format->value)->translatedFormat('j F Y'),
            '{nama_perusahaan}' => (string) $this->clean($input->company),
            '{posisi}' => (string) $this->clean($input->position),
            '{alamat_perusahaan}' => $address ?? '',
            '{penerima}' => $this->clean($input->recipient) ?? config('lamaran.default_recipient')[$format->value],
            '{sumber_lowongan}' => $source ?? '',
            '{lampiran}' => implode("\n", array_map(fn (string $name, int $i) => ($i + 1).'. '.$name, $attachments, array_keys($attachments))),
            '{jumlah_lampiran}' => (string) count($attachments),
            '{paragraf_peran}' => $paragraph,
            '{alasan_tertarik}' => $reasonText,
            '{ttl}' => $profile->birthPlaceDate(),
            '{alamat}' => $profile->address(),
        ];
        $noSourceSentence = $isIndonesian && $source === null ? $profile->noSourceSentence() : null;
        $fill = fn (string $template) => $this->fill($template, $values, $noSourceSentence, $attachments === [], $address === null, $reasonText === '');

        [$text, $letterWarnings] = $fill($profile->template($format));
        [$plainText, $plainWarnings] = $hasAddons ? $fill($profile->textTemplate($format)) : [null, []];
        array_push($warnings, ...$letterWarnings, ...$plainWarnings);

        if (in_array('SKCK', $attachments, true)) {
            $expiry = $profile->expiryOf('SKCK');
            if ($expiry !== null && $expiry->lessThan($today->startOfDay())) {
                $warnings[] = 'SKCK sudah kedaluwarsa (berlaku sampai '.$expiry->locale('id')->translatedFormat('j F Y').')';
            }
        }

        return new CoverLetterDraft(
            text: $text,
            paragraph: $paragraphCode,
            warnings: array_values(array_unique($warnings)),
            filename: $this->filename($input),
            motivation: $motivationCode,
            plainText: $plainText,
            reasonText: $reasonText,
        );
    }

    /**
     * Menyusun satu template (surat atau versi teks) dengan isian yang sudah dihitung.
     *
     * @param  array<string, string>  $values  Isian kecuali {ruang_tanda_tangan}.
     * @param  ?string  $noSourceSentence  Kalimat pengganti kalau sumber lowongan kosong (hanya Format A).
     * @return array{0: string, 1: list<string>} Teks dan peringatan isian yang tidak dikenal.
     */
    private function fill(string $template, array $values, ?string $noSourceSentence, bool $noAttachments, bool $noAddress, bool $noReason): array
    {
        $lines = explode("\n", $template);
        $warnings = [];

        // Langkah 2: kalimat pengganti saat sumber lowongan kosong. Dikerjakan pada template,
        // sebelum isian diisi, supaya titik di nama perusahaan ("Tbk.") tidak menggeser potongan.
        if ($noSourceSentence !== null) {
            $lines = array_map(fn (string $line) => str_contains($line, '{sumber_lowongan}')
                ? $this->replaceFirstSentence($line, $noSourceSentence)
                : $line, $lines);
        }

        // Langkah 3: tanpa lampiran, bagian lampiran hilang seluruhnya.
        if ($noAttachments) {
            $lines = array_filter($lines, fn (string $line) => ! str_starts_with($line, 'Lampiran')
                && ! str_ends_with(rtrim($line), 'lampirkan:')
                && trim($line) !== '{lampiran}');
        }

        // Langkah 4: baris isian opsional yang kosong dihapus.
        $lines = array_filter($lines, fn (string $line) => ! ($noAddress && str_contains($line, '{alamat_perusahaan}'))
            && ! ($noReason && str_contains($line, '{alasan_tertarik}')));

        $template = implode("\n", $lines);

        // Langkah 1: isian yang tidak dikenal dicari di template (teks dokumen), bukan di hasil akhir.
        preg_match_all('/\{([a-z_]+)\}/', $template, $found);
        foreach (array_unique($found[1]) as $name) {
            if (! in_array($name, self::KNOWN_PLACEHOLDERS, true)) {
                $warnings[] = "Isian tidak dikenal di template: {{$name}}";
            }
        }

        // Langkah 5: semua isian diisi dalam satu kali strtr, jadi input yang berisi "{posisi}" tidak ikut diganti.
        $text = strtr($template, $values);

        // Langkah 6: rapatkan baris kosong berlebih.
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        // Langkah 7: ruang tanda tangan dibuat setelah perapatan, supaya tidak ikut dirapatkan.
        $text = str_replace('{ruang_tanda_tangan}', '', $text);

        return [trim($text), $warnings];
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
