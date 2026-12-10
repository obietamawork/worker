<?php

namespace App\Vacancies\Checking;

use App\Profile\Profile;
use Carbon\CarbonImmutable;

/** Fakta pemilik untuk mengecek syarat lowongan (rancangan Plan 4 5.3): dari Bank Jawaban dan Data Pribadi. */
final readonly class OwnerFacts
{
    public function __construct(
        public ?float $ipk,
        public ?int $graduationYear,
        public ?string $major,
        public CarbonImmutable $birthDate,
    ) {}

    public static function fromProfile(Profile $profile): self
    {
        $ipk = $profile->answer('IPK');
        $year = $profile->answer('Tahun lulus');

        return new self(
            ipk: $ipk !== null && preg_match('/\d+(?:[.,]\d+)?/', $ipk, $m) ? (float) str_replace(',', '.', $m[0]) : null,
            graduationYear: $year !== null && preg_match('/\b(?:19|20)\d{2}\b/', $year, $m) ? (int) $m[0] : null,
            major: $profile->answer('Program studi'),
            birthDate: $profile->birthDate(),
        );
    }
}
