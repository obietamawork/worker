<?php

namespace App\Jobs;

use App\Models\VacancyRun;
use App\Vacancies\Analysis\AnalysisRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Satu proses analisis AI lowongan (massal atau satu lowongan). */
class AnalyzeVacancies implements ShouldQueue
{
    use Queueable;

    /** Lebih pendek dari batas "macet" RunStarter (30 menit). */
    public int $timeout = 1500;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(AnalysisRunner $runner): void
    {
        $run = VacancyRun::findOrFail($this->runId);

        try {
            $runner->run($run);
        } catch (Throwable $e) {
            $this->markFailed($run, $e);
        }
    }

    /** Dipanggil Laravel bila job mati di luar handle (mis. waktu habis). */
    public function failed(?Throwable $e): void
    {
        $run = VacancyRun::find($this->runId);
        if ($run !== null && in_array($run->status, ['queued', 'running'], true)) {
            $this->markFailed($run, $e);
        }
    }

    private function markFailed(VacancyRun $run, ?Throwable $e): void
    {
        $run->update(['status' => 'failed', 'message' => mb_substr($e?->getMessage() ?: 'Gagal tanpa pesan.', 0, 255), 'finished_at' => now()]);
    }
}
