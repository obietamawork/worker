<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ApplicationMessages;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Data lamaran dan jawaban penting yang diisi di form. Status diubah lewat ApplicationStatusRequest.
 */
class ApplicationUpdateRequest extends FormRequest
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
            'source' => ['nullable', 'string', 'max:150'],
            'job_url' => ['nullable', 'string', 'url:http,https', 'max:2000'],
            'applied_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'form_answers' => ['nullable', 'array', 'max:50'],
            'form_answers.*' => ['array:question,answer'],
            'form_answers.*.question' => ['required', 'string', 'max:200'],
            'form_answers.*.answer' => ['required', 'string', 'max:2000'],
        ];
    }

    /** @return list<array{question: string, answer: string}> */
    public function formAnswers(): array
    {
        return array_values(array_map(
            fn (array $row) => ['question' => $row['question'], 'answer' => $row['answer']],
            $this->validated('form_answers') ?? [],
        ));
    }
}
