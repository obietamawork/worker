<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SettingsMessages;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use App\Vacancies\Fetch\DomainBlocklist;
use App\Vacancies\Fetch\UrlNormalizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class WatchedPageRequest extends FormRequest
{
    use SettingsMessages;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'url' => is_string($this->input('url')) ? trim($this->input('url')) : $this->input('url'),
            'company' => is_string($this->input('company')) && trim($this->input('company')) !== '' ? trim($this->input('company')) : null,
        ]);
    }

    public function rules(): array
    {
        $page = $this->route('page');
        $ignoreId = $page instanceof WatchedPage ? $page->id : null;

        return [
            'url' => ['required', 'string', 'max:500', 'url', 'starts_with:http://,https://', function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
                $normalized = UrlNormalizer::normalize((string) $value);
                if ($normalized === null) {
                    $fail('Link halaman karier tidak valid.');

                    return;
                }
                if (DomainBlocklist::blocks($normalized, AiSettings::load()->blockedDomains)) {
                    $fail('Domain ini ada di daftar blokir.');

                    return;
                }
                if (WatchedPage::where('url', $normalized)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
                    $fail('Halaman ini sudah dipantau.');
                }
            }],
            'company' => ['nullable', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    public function normalizedUrl(): string
    {
        return (string) UrlNormalizer::normalize((string) $this->validated('url'));
    }
}
