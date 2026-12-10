<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ApplicationMessages;
use Illuminate\Foundation\Http\FormRequest;

/** Perbaikan nama perusahaan dan posisi yang salah terbaca dari halaman lowongan. */
class VacancyUpdateRequest extends FormRequest
{
    use ApplicationMessages;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:150'],
        ];
    }
}
