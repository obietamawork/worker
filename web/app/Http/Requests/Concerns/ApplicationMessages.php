<?php

namespace App\Http\Requests\Concerns;

/**
 * Pesan validasi berbahasa Indonesia untuk semua form lamaran.
 */
trait ApplicationMessages
{
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'string' => ':Attribute harus berupa teks.',
            'max' => ':Attribute maksimal :max karakter.',
            'date' => ':Attribute harus berupa tanggal yang valid.',
            'url' => ':Attribute harus berupa URL yang valid.',
            'array' => ':Attribute tidak valid.',
            'enum' => ':Attribute tidak dikenal.',
            'form_answers.max' => 'Jawaban penting maksimal :max baris.',
        ];
    }

    public function attributes(): array
    {
        return [
            'company' => 'nama perusahaan',
            'position' => 'posisi',
            'status' => 'status',
            'happened_on' => 'tanggal',
            'source' => 'sumber lowongan',
            'job_url' => 'link lowongan',
            'applied_on' => 'tanggal dilamar',
            'notes' => 'catatan',
            'note' => 'catatan',
            'form_answers' => 'jawaban penting',
            'form_answers.*.question' => 'pertanyaan',
            'form_answers.*.answer' => 'jawaban',
        ];
    }
}
