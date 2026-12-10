<?php

namespace App\CoverLetter;

/**
 * Kalimat motivasi per jenis peran di CoverLetter.md (### M1. sampai ### M7.).
 */
enum MotivationCode: string
{
    case M1 = 'M1';
    case M2 = 'M2';
    case M3 = 'M3';
    case M4 = 'M4';
    case M5 = 'M5';
    case M6 = 'M6';
    case M7 = 'M7';

    public function label(): string
    {
        return match ($this) {
            self::M1 => 'Software Engineer / Developer',
            self::M2 => 'AI Engineer',
            self::M3 => 'Solutions / Technical Consultant',
            self::M4 => 'Business Development',
            self::M5 => 'Sales',
            self::M6 => 'Management Trainee',
            self::M7 => 'R&D',
        };
    }
}
