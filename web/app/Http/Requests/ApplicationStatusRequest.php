<?php

namespace App\Http\Requests;

use App\Applications\ApplicationStatus;
use App\Http\Requests\Concerns\ApplicationMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Perubahan status lamaran. Boleh mundur, sama dengan status sekarang, atau bertanggal di masa depan.
 */
class ApplicationStatusRequest extends FormRequest
{
    use ApplicationMessages;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
            'happened_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
