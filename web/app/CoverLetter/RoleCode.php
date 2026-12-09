<?php

namespace App\CoverLetter;

enum RoleCode: string
{
    case R1 = 'R1';
    case R2 = 'R2';
    case R3 = 'R3';
    case R4 = 'R4';

    public function label(): string
    {
        return match ($this) {
            self::R1 => 'Developer / Software Engineer',
            self::R2 => 'AI Engineer',
            self::R3 => 'Solutions / Technical Consultant',
            self::R4 => 'Business Development / Sales / MT',
        };
    }
}
