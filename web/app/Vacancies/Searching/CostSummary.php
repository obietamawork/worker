<?php

namespace App\Vacancies\Searching;

use App\Models\AiCall;
use Carbon\CarbonImmutable;

/** Biaya pencarian AI hari ini dan bulan ini, menurut kalender Asia/Jakarta. */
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

    public function callsToday(): int
    {
        return $this->between('day')->count();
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
