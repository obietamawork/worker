<?php

namespace App\Vacancies;

use App\Jobs\CheckWatchedPages;
use App\Jobs\SearchWithAi;
use App\Models\VacancyRun;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Memulai satu putaran pencarian; tidak dobel, dan putaran yang macet lebih dari 30 menit tidak menghalangi. */
final class RunStarter
{
    public const KINDS = ['pantauan', 'ai'];

    public const STALE_MINUTES = 30;

    public const STALE_MESSAGE = 'Terhenti (lebih dari 30 menit tanpa selesai).';

    /** Antre atau berjalan lebih dari 30 menit: worker mati atau dibunuh di tengah jalan. */
    public static function isStale(VacancyRun $run): bool
    {
        return in_array($run->status, ['queued', 'running'], true)
            && $run->created_at !== null
            && $run->created_at->lt(now()->subMinutes(self::STALE_MINUTES));
    }

    public function start(string $kind): ?VacancyRun
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Jenis putaran tidak dikenal: {$kind}");
        }

        $run = DB::transaction(function () use ($kind): ?VacancyRun {
            $open = VacancyRun::where('kind', $kind)->whereIn('status', ['queued', 'running']);
            $cutoff = now()->subMinutes(self::STALE_MINUTES);

            if ((clone $open)->where('created_at', '>=', $cutoff)->exists()) {
                return null;
            }

            (clone $open)->where('created_at', '<', $cutoff)->update([
                'status' => 'failed',
                'message' => self::STALE_MESSAGE,
                'finished_at' => now(),
            ]);

            return VacancyRun::create(['kind' => $kind, 'status' => 'queued']);
        });

        if ($run !== null) {
            $kind === 'ai' ? SearchWithAi::dispatch($run->id) : CheckWatchedPages::dispatch($run->id);
        }

        return $run;
    }
}
