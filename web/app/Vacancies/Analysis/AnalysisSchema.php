<?php

namespace App\Vacancies\Analysis;

/**
 * JSON schema ketat untuk jawaban analisis lowongan (rancangan Plan 5 4.4). Kunci berbahasa Indonesia karena
 * prompt berbahasa Indonesia; AnalysisValidator mengubahnya menjadi bentuk tersimpan berkunci Inggris.
 */
final class AnalysisSchema
{
    public const NAME = 'analisis_lowongan';

    public const ROLES = ['IT/AI', 'Solutions', 'Business Development', 'Sales', 'MT', 'R&D', 'Lainnya'];

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $text = fn (string $description) => ['type' => ['string', 'null'], 'description' => $description];
        $integer = fn (string $description) => ['type' => ['integer', 'null'], 'description' => $description];

        $properties = [
            'lokasi' => $text('Kutipan persis lokasi kerja dari iklan, atau null.'),
            'gaji' => $text('Kutipan persis gaji dari iklan, atau null kalau tidak dicantumkan. Jangan menebak.'),
            'batas_waktu' => $text('Batas akhir lamaran dalam format YYYY-MM-DD, atau null.'),
            'batas_waktu_kutipan' => $text('Kutipan persis kalimat batas akhir lamaran dari iklan, atau null.'),
            'ipk_min' => ['type' => ['number', 'null'], 'description' => 'IPK minimal yang tertulis di iklan, atau null.'],
            'usia_maks' => $integer('Usia maksimal (tahun) yang tertulis di iklan, atau null.'),
            'pengalaman_min_tahun' => $integer('Pengalaman minimal (tahun) yang tertulis; 0 kalau lulusan baru diterima; null kalau tidak disebut.'),
            'lulus_dari' => $integer('Tahun lulus paling awal yang diterima, atau null.'),
            'lulus_sampai' => $integer('Tahun lulus paling akhir yang diterima, atau null.'),
            'jurusan_diminta' => $text('Kutipan persis jurusan/pendidikan yang diminta iklan, atau null.'),
            'jurusan_cocok' => ['type' => 'string', 'enum' => ['ya', 'tidak', 'ragu']],
            'jurusan_alasan' => ['type' => 'string', 'description' => 'Satu kalimat alasan putusan jurusan.'],
            'tanda_penipuan' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['tanda', 'kutipan'],
                    'properties' => [
                        'tanda' => ['type' => 'string'],
                        'kutipan' => ['type' => 'string', 'description' => 'Kutipan persis dari iklan.'],
                    ],
                ],
            ],
            'kategori_peran' => ['type' => 'string', 'enum' => self::ROLES],
            'skor' => ['type' => 'integer', 'description' => 'Kecocokan pelamar untuk posisi ini, 0-100.'],
            'alasan_skor' => ['type' => 'string'],
            'fakta_perusahaan' => $text('Kutipan persis satu fakta konkret tentang perusahaan dari iklan, atau null.'),
            'kalimat_id' => $text('Satu kalimat surat lamaran bahasa Indonesia, atau null.'),
            'kalimat_en' => $text('Satu kalimat surat lamaran bahasa Inggris, atau null.'),
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => array_keys($properties),
            'properties' => $properties,
        ];
    }
}
