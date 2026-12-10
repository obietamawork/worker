<?php

namespace App\Vacancies\Searching;

use App\Models\SearchKeyword;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Kata kunci aktif yang paling lama tidak dipakai; kata kunci yang dipakai dalam 3 hari terakhir dilewati. */
final class KeywordPicker
{
    private const REST_DAYS = 3;

    /** @return Collection<int, SearchKeyword> */
    public function pick(int $limit, CarbonImmutable $now): Collection
    {
        if ($limit <= 0) {
            return new Collection;
        }

        return SearchKeyword::query()
            ->where('active', true)
            ->where(fn ($q) => $q->whereNull('last_used_at')->orWhere('last_used_at', '<=', $now->subDays(self::REST_DAYS)))
            ->orderByRaw('last_used_at is not null')
            ->orderBy('last_used_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
