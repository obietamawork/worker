<?php

namespace App\Vacancies\Searching;

use App\Models\AiCall;
use Carbon\CarbonImmutable;

/** Biaya AI (pencarian dan analisis) hari ini dan bulan ini, menurut kalender Asia/Jakarta. */
final class CostSummary
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function today(): float
    {
        return round((float) $this->between('day')->sum('cost'), 6);
    }

    public function month(): float
    {
        return round((float) $this->between('month')->sum('cost'), 6);
    }

    /** Jumlah pencarian hari ini, untuk batas pencarian per hari; panggilan analisis tidak dihitung. */
    public function callsToday(): int
    {
        return $this->between('day')->where('engine', '!=', AiCall::ANALYSIS_ENGINE)->count();
    }

    /** Jumlah analisis lowongan hari ini, untuk batas analisis per hari. */
    public function analysesToday(): int
    {
        return $this->between('day')->where('engine', AiCall::ANALYSIS_ENGINE)->count();
    }

    private function between(string $unit)
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        [$from, $to] = $unit === 'day'
            ? [$now->startOfDay(), $now->endOfDay()]
            : [$now->startOfMonth(), $now->endOfMonth()];

        return AiCall::query()->whereBetween('created_at', [$from->utc(), $to->utc()]);
    }
}
