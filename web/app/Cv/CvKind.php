<?php

namespace App\Cv;

/** Jenis dokumen: CV (dengan foto) atau Resume (tanpa foto, aman untuk ATS). Isinya sama. */
enum CvKind: string
{
    case Cv = 'cv';
    case Resume = 'resume';

    public function withPhoto(): bool
    {
        return $this === self::Cv;
    }

    public function label(): string
    {
        return match ($this) {
            self::Cv => 'CV',
            self::Resume => 'Resume',
        };
    }

    /** Awalan nama file, misalnya "CV" pada CV_Nama_ID.pdf. */
    public function filePrefix(): string
    {
        return $this->label();
    }
}
