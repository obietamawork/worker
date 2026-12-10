<?php

namespace App\Jobs;

use App\Models\VacancyRun;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use App\Vacancies\Watching\WatchedPageChecker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Satu putaran mode gratis: cek semua perusahaan pantauan yang aktif. */
class CheckWatchedPages implements ShouldQueue
{
    use Queueable;

    /** Lebih pendek dari batas "macet" RunStarter (30 menit). */
    public int $timeout = 1500;

    public int $tries = 1;

    public function __construct(public int $runId) {}

    public function handle(WatchedPageChecker $checker): void
    {
        $run = VacancyRun::findOrFail($this->runId);
        $run->update(['status' => 'running', 'started_at' => now()]);

        try {
            $pages = WatchedPage::where('active', true)->orderBy('id')->get();
            $summary = ['new' => 0, 'known' => 0, 'skipped' => 0, 'failed' => 0, 'pages' => $pages->count()];

            if ($pages->isEmpty()) {
                $run->update(['status' => 'done', 'summary' => $summary, 'message' => 'Belum ada perusahaan pantauan. Tambahkan di Pengaturan.', 'finished_at' => now()]);

                return;
            }

            $blocked = AiSettings::load()->blockedDomains;
            foreach ($pages as $page) {
                $result = $checker->check($page, $blocked);
                foreach (['new', 'known', 'skipped', 'failed'] as $key) {
                    $summary[$key] += $result[$key];
                }
            }

            $run->update([
                'status' => 'done',
                'summary' => $summary,
                'message' => "{$summary['pages']} halaman dicek: {$summary['new']} lowongan baru.",
                'finished_at' => now(),
            ]);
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
