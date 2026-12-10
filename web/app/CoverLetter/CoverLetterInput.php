<?php

namespace App\CoverLetter;

/**
 * Isian dari form "Buat Cover Letter".
 */
final readonly class CoverLetterInput
{
    /**
     * @param  list<string>  $attachments  Nama lampiran sesuai urutan centang (hanya dipakai Format A).
     * @param  RoleCode|null  $paragraph  Pilihan manual; null berarti dipilih otomatis dari kata kunci.
     * @param  MotivationCode|null  $motivation  Pilihan manual; null berarti dipilih otomatis dari kata kunci.
     * @param  bool  $withoutMotivation  Pemilik memilih "Tanpa kalimat motivasi".
     */
    public function __construct(
        public string $company,
        public string $position,
        public LetterFormat $format,
        public ?string $address = null,
        public ?string $recipient = null,
        public ?string $source = null,
        public array $attachments = [],
        public ?string $adText = null,
        public ?string $reason = null,
        public ?RoleCode $paragraph = null,
        public ?MotivationCode $motivation = null,
        public bool $withoutMotivation = false,
    ) {}
}
