<?php

namespace App\Cv;

/** Versi CV menurut jenis lowongan: Teknologi (IT/AI, Solutions, R&D) atau Bisnis (Sales, MT, BD). */
enum CvVariant: string
{
    case Technology = 'teknologi';
    case Business = 'bisnis';

    public function label(): string
    {
        return match ($this) {
            self::Technology => 'Teknologi',
            self::Business => 'Bisnis',
        };
    }
}
