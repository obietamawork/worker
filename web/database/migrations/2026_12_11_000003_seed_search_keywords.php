<?php

use App\Vacancies\Searching\KeywordSeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kata kunci awal untuk "Cari dengan AI": kategori peran × kota target. Tidak berisi data pribadi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (KeywordSeed::queries() as $query) {
            DB::table('search_keywords')->insertOrIgnore([
                'query' => $query,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('search_keywords')->whereIn('query', KeywordSeed::queries())->delete();
    }
};
