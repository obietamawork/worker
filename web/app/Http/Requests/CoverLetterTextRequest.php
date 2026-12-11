<?php

namespace App\Http\Requests;

use App\CoverLetter\LetterFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Versi teks yang baru disalin dari form cover letter, untuk dicatat sebagai lamaran.
 */
class CoverLetterTextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:10000'],
            'company' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:150'],
            'format' => ['required', Rule::enum(LetterFormat::class)],
            'source' => ['nullable', 'string', 'max:150'],
            'vacancy_id' => ['nullable', 'integer', 'exists:vacancies,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'vacancy_id.integer' => 'Lowongan tidak ditemukan.',
            'vacancy_id.exists' => 'Lowongan tidak ditemukan.',
            'required' => ':Attribute wajib diisi.',
            'string' => ':Attribute harus berupa teks.',
            'max' => ':Attribute maksimal :max karakter.',
            'format' => 'Format surat harus Indonesia atau Inggris.',
        ];
    }

    public function attributes(): array
    {
        return [
            'text' => 'teks',
            'company' => 'nama perusahaan',
            'position' => 'posisi',
            'format' => 'format surat',
            'source' => 'sumber lowongan',
        ];
    }
}
