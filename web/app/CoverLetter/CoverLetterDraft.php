<?php

namespace App\CoverLetter;

final readonly class CoverLetterDraft
{
    /**
     * @param  list<string>  $warnings
     * @param  ?MotivationCode  $motivation  Kalimat motivasi yang dipakai; null kalau tidak ada.
     * @param  ?string  $plainText  Versi teks untuk kolom isian; null kalau snapshot profil belum memuat template versi teks.
     * @param  string  $reasonText  Isi {alasan_tertarik}: alasan dari form lalu kalimat motivasi; '' kalau keduanya kosong.
     */
    public function __construct(
        public string $text,
        public RoleCode $paragraph,
        public array $warnings,
        public string $filename,
        public ?MotivationCode $motivation = null,
        public ?string $plainText = null,
        public string $reasonText = '',
    ) {}
}
