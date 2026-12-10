<?php

namespace App\Vacancies\Reading;

use Carbon\CarbonImmutable;

/** Hasil membaca satu halaman lowongan tanpa AI. */
final readonly class ReadPage
{
    public function __construct(
        public ?string $position,
        public ?string $company,
        public ?string $location,
        public ?string $employmentType,
        public ?string $salary,
        public ?CarbonImmutable $deadline,
        public ?CarbonImmutable $postedOn,
        public string $adText,
        public bool $structured,
    ) {}
}
