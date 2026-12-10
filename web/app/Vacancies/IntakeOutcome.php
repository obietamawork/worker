<?php

namespace App\Vacancies;

enum IntakeOutcome: string
{
    case New = 'baru';
    case Known = 'sudah_ada';
    case Skipped = 'dilewati';
    case Failed = 'gagal';
}
