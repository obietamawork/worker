<?php

namespace App\Vacancies\Searching;

/**
 * Isi awal kata kunci "Cari dengan AI": kategori peran × kota target (rancangan Plan 4 5.5).
 */
final class KeywordSeed
{
    private const ROLES = [
        'software engineer', 'AI engineer', 'solutions engineer', 'business development', 'sales',
        'management trainee', 'R&D',
    ];

    private const CITIES = ['Jakarta', 'Semarang', 'Surakarta', 'Yogyakarta', 'Surabaya', 'Bandung'];

    /** @return list<string> */
    public static function queries(): array
    {
        $queries = [];
        foreach (self::ROLES as $role) {
            foreach (self::CITIES as $city) {
                $queries[] = "lowongan {$role} fresh graduate {$city}";
            }
        }

        return $queries;
    }
}
