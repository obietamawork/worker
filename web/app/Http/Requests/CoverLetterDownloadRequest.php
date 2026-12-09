<?php

namespace App\Http\Requests;

class CoverLetterDownloadRequest extends CoverLetterMeasureRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            // Nama file ikut ke header Content-Disposition: hanya karakter aman.
            'filename' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+\.pdf$/D'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'filename.required' => 'Nama file kosong.',
            'filename.regex' => 'Nama file hanya boleh berisi huruf, angka, garis bawah, dan tanda hubung, diakhiri .pdf.',
            'filename.max' => 'Nama file terlalu panjang.',
        ];
    }
}
