<?php

namespace App\Vacancies\Fetch;

/**
 * Aturan robots.txt untuk "User-agent: *": Allow/Disallow dengan pencocokan awalan terpanjang,
 * "*" sebagai wildcard dan "$" sebagai akhir URL. Kalau sama panjang, Allow menang.
 */
final class RobotsTxt
{
    /** @param list<array{allow: bool, pattern: string}> $rules */
    private function __construct(private array $rules) {}

    public static function fromText(string $text): self
    {
        $rules = [];
        $agents = [];
        $inRules = false;
        $applies = false;

        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }

            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);

            if ($field === 'user-agent') {
                // Baris User-agent setelah aturan memulai grup baru.
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($value);
                $applies = in_array('*', $agents, true);

                continue;
            }

            if ($field === 'allow' || $field === 'disallow') {
                $inRules = true;
                if ($applies && $value !== '') {
                    $rules[] = ['allow' => $field === 'allow', 'pattern' => $value];
                }
            }
        }

        return new self($rules);
    }

    public function allows(string $pathWithQuery): bool
    {
        $best = null;

        foreach ($this->rules as $rule) {
            if (! $this->matches($rule['pattern'], $pathWithQuery)) {
                continue;
            }

            $length = strlen($rule['pattern']);
            if ($best === null || $length > $best['length'] || ($length === $best['length'] && $rule['allow'])) {
                $best = ['length' => $length, 'allow' => $rule['allow']];
            }
        }

        return $best === null || $best['allow'];
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $pattern = $anchored ? substr($pattern, 0, -1) : $pattern;
        $regex = '#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).($anchored ? '$' : '').'#';

        return preg_match($regex, $path) === 1;
    }
}
