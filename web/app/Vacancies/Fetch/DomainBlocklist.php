<?php

namespace App\Vacancies\Fetch;

/**
 * Situs yang tidak boleh dibuka otomatis (rancangan Plan 4 5.2). Subdomain ikut terblokir.
 */
final class DomainBlocklist
{
    /** @param list<string> $domains */
    public static function blocks(string $url, array $domains): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        if ($host === '') {
            return false;
        }

        foreach ($domains as $domain) {
            $domain = preg_replace('/^www\./', '', strtolower(trim($domain)));
            if ($domain !== '' && ($host === $domain || str_ends_with($host, '.'.$domain))) {
                return true;
            }
        }

        return false;
    }
}
