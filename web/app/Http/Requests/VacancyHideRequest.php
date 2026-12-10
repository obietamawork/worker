<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Lowongan tidak pernah dihapus, hanya disembunyikan dengan alasan. */
class VacancyHideRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan wajib diisi.',
            'reason.string' => 'Alasan harus berupa teks.',
            'reason.max' => 'Alasan maksimal :max karakter.',
        ];
    }
}
