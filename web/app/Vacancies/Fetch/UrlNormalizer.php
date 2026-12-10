<?php

namespace App\Vacancies\Fetch;

/**
 * Bentuk baku URL lowongan, supaya lowongan yang sama dari link berbeda (parameter pelacak, "/" di akhir)
 * dikenali sebagai lowongan yang sudah ada (rancangan Plan 4 5.5).
 */
final class UrlNormalizer
{
    private const TRACKING = '/^(utm_.*|gclid|fbclid)$/i';

    public static function normalize(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }
        if ($path === '/') {
            $path = '';
        }

        $query = '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            $kept = array_filter(
                explode('&', $parts['query']),
                fn (string $pair) => $pair !== '' && ! preg_match(self::TRACKING, explode('=', $pair, 2)[0]),
            );
            $query = $kept === [] ? '' : '?'.implode('&', $kept);
        }

        return "{$scheme}://{$host}{$port}{$path}{$query}";
    }

    /** Halaman hasil pencarian atau daftar kategori, bukan satu lowongan. */
    public static function looksLikeListing(string $url): bool
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        if (preg_match('#/q-|/search|/loker-di/|/kategori/|/departments?/#', $path)) {
            return true;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        return array_key_exists('q', $params);
    }
}
