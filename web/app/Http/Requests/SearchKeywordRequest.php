<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SettingsMessages;
use App\Models\SearchKeyword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchKeywordRequest extends FormRequest
{
    use SettingsMessages;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('query'))) {
            $this->merge(['query' => trim((string) preg_replace('/\s+/u', ' ', $this->input('query')))]);
        }
    }

    public function rules(): array
    {
        $keyword = $this->route('keyword');

        return [
            'query' => ['required', 'string', 'max:150', Rule::unique('search_keywords', 'query')->ignore($keyword instanceof SearchKeyword ? $keyword->id : null)],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
