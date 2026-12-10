<?php

namespace App\Http\Requests;

use App\Applications\ApplicationStatus;
use App\Http\Requests\Concerns\ApplicationMessages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Lamaran yang ditambah manual, mis. lewat Easy Apply tanpa cover letter dari aplikasi ini.
 */
class ApplicationStoreRequest extends FormRequest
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
            'status' => ['required', Rule::enum(ApplicationStatus::class)],
            'happened_on' => ['required', 'date'],
            'source' => ['nullable', 'string', 'max:150'],
            // Ditampilkan sebagai link yang bisa diklik: hanya http/https.
            'job_url' => ['nullable', 'string', 'url:http,https', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
