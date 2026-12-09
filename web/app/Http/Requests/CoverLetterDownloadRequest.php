<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CoverLetterDownloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:10000'],
            // Nama file ikut ke header Content-Disposition: hanya karakter aman.
            'filename' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-]+\.pdf$/D'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.required' => 'Teks surat kosong.',
            'text.max' => 'Teks surat maksimal :max karakter.',
            'filename.required' => 'Nama file kosong.',
            'filename.regex' => 'Nama file hanya boleh berisi huruf, angka, garis bawah, dan tanda hubung, diakhiri .pdf.',
            'filename.max' => 'Nama file terlalu panjang.',
        ];
    }
}
