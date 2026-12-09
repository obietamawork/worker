<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Teks surat (hasil pratinjau atau hasil edit) yang akan dijadikan PDF.
 */
class CoverLetterMeasureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.required' => 'Teks surat kosong.',
            'text.max' => 'Teks surat maksimal :max karakter.',
        ];
    }
}
