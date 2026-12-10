<?php

namespace App\Vacancies\Searching;

/** Alamat halaman karier yang diusulkan untuk dipantau gratis, ditebak dari URL lowongan yang ditemukan AI. */
final class SuggestedWatchUrl
{
    private const CAREER_SEGMENT = '/^(jobs?|careers?|karir|lowongan|loker|vacanc(y|ies)|openings?)$/i';

    private function __construct() {}

    public static function from(string $url): string
    {
        $parts = parse_url($url);
        $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        $kept = [];
        foreach (explode('/', trim($parts['path'] ?? '', '/')) as $segment) {
            if ($segment === '') {
                continue;
            }
            $kept[] = $segment;
            if (preg_match(self::CAREER_SEGMENT, $segment)) {
                return $origin.'/'.implode('/', $kept);
            }
        }

        return $origin;
    }
}
