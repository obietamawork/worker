<?php

namespace App\Applications;

/**
 * Status lamaran, dalam urutan yang ditampilkan di aplikasi.
 */
enum ApplicationStatus: string
{
    case Prepared = 'disiapkan';
    case Applied = 'dilamar';
    case Test = 'tes';
    case Interview = 'wawancara';
    case Rejected = 'ditolak';
    case Accepted = 'diterima';

    public function label(): string
    {
        return match ($this) {
            self::Prepared => 'Disiapkan',
            self::Applied => 'Dilamar',
            self::Test => 'Tes',
            self::Interview => 'Wawancara',
            self::Rejected => 'Ditolak',
            self::Accepted => 'Diterima',
        };
    }

    /** Lamaran yang sudah selesai: tidak ditimpa oleh surat baru untuk perusahaan dan posisi yang sama. */
    public function isFinal(): bool
    {
        return $this === self::Rejected || $this === self::Accepted;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
