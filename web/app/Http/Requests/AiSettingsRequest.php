<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SettingsMessages;
use App\Settings\AiSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AiSettingsRequest extends FormRequest
{
    use SettingsMessages;

    private const DOMAIN = '/^[a-z0-9.-]+\.[a-z]{2,}$/';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'model' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9._-]+\/[a-z0-9._:-]+$/i'],
            'engine' => ['required', Rule::in(array_column(AiSettings::engines(), 'value'))],
            'per_run' => ['required', 'integer', 'between:1,30'],
            'per_day' => ['required', 'integer', 'between:1,200'],
            // 'sometimes': form lama tanpa isian analisis tetap bisa disimpan; nilai yang ada dipertahankan.
            'analysis_model' => ['sometimes', 'required', 'string', 'max:100', 'regex:/^[a-z0-9._-]+\/[a-z0-9._:-]+$/i'],
            'analysis_per_run' => ['sometimes', 'required', 'integer', 'between:1,50'],
            'analysis_per_day' => ['sometimes', 'required', 'integer', 'between:1,300'],
            'blocked_domains' => ['nullable', 'string', 'max:5000', function (string $attribute, mixed $value, Closure $fail): void {
                foreach (preg_split('/\R/u', (string) $value) ?: [] as $line) {
                    $line = trim($line);
                    if ($line !== '' && ! preg_match(self::DOMAIN, self::domain($line))) {
                        $fail("Baris \"{$line}\" bukan nama domain.");

                        return;
                    }
                }
            }],
        ];
    }

    /** @return list<string> domain unik, huruf kecil, tanpa "www." */
    public function blockedDomains(): array
    {
        $domains = [];
        foreach (preg_split('/\R/u', (string) $this->validated('blocked_domains')) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $domains[] = self::domain($line);
            }
        }

        return array_values(array_unique($domains));
    }

    private static function domain(string $line): string
    {
        $line = strtolower(trim($line));

        return str_starts_with($line, 'www.') ? substr($line, 4) : $line;
    }
}
