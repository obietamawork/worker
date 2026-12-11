<?php

namespace App\Http\Requests;

use App\CoverLetter\LetterFormat;
use Illuminate\Validation\Rule;

class CoverLetterDownloadRequest extends CoverLetterMeasureRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // Nama file ikut ke header Content-Disposition: hanya karakter aman.
            'filename' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+\.pdf$/D'],
            // Data surat yang sedang tampil, untuk mencatat lamaran. Opsional: halaman lama tidak mengirimnya.
            'company' => ['nullable', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:150'],
            'format' => ['nullable', Rule::enum(LetterFormat::class)],
            'source' => ['nullable', 'string', 'max:150'],
            // Form dibuka dari baris lowongan: lamarannya ditautkan ke lowongan itu.
            'vacancy_id' => ['nullable', 'integer', 'exists:vacancies,id'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'vacancy_id.integer' => 'Lowongan tidak ditemukan.',
            'vacancy_id.exists' => 'Lowongan tidak ditemukan.',
            'filename.required' => 'Nama file kosong.',
            'filename.regex' => 'Nama file hanya boleh berisi huruf, angka, garis bawah, dan tanda hubung, diakhiri .pdf.',
            'filename.max' => 'Nama file terlalu panjang.',
        ];
    }
}
