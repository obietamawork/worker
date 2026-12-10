<?php

namespace App\Cv;

/** Bahasa CV/Resume: teks ID diambil dari CV.md, teks EN dari Resume.md. */
enum CvLanguage: string
{
    case Indonesian = 'id';
    case English = 'en';

    /** Label pendek untuk nama file dan pesan, misalnya "ID". */
    public function label(): string
    {
        return strtoupper($this->value);
    }
}
