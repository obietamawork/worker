<?php

namespace App\CoverLetter;

enum LetterFormat: string
{
    /** Format A: surat lamaran formal bahasa Indonesia. */
    case Indonesian = 'id';

    /** Format B: cover letter bahasa Inggris. */
    case English = 'en';
}
