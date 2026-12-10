<?php

namespace App\Vacancies\Watching;

use App\Models\WatchedPage;
use App\Vacancies\Fetch\PageFetcher;
use App\Vacancies\IntakeOutcome;
use App\Vacancies\VacancyIntake;

/** Mode gratis (rancangan Plan 4 5.4): buka halaman karier pantauan, ambil link lowongannya, masukkan yang belum pernah dilihat. */
final class WatchedPageChecker
{
    public function __construct(
        private PageFetcher $fetcher,
        private LinkCollector $links,
        private VacancyIntake $intake,
    ) {}

    /**
     * @param  list<string>  $blockedDomains
     * @return array{new: int, known: int, skipped: int, failed: int, message: string}
     */
    public function check(WatchedPage $page, array $blockedDomains): array
    {
        $counts = ['new' => 0, 'known' => 0, 'skipped' => 0, 'failed' => 0];

        $fetched = $this->fetcher->fetch($page->url, $blockedDomains);
        if (! $fetched->ok()) {
            return $this->finish($page, $counts, $fetched->message);
        }

        $links = $this->links->collect((string) $fetched->html, $page->url);
        if ($links === []) {
            return $this->finish($page, $counts, 'Tidak ada link lowongan yang terbaca. Situs ini mungkin butuh browser.');
        }

        foreach ($links as $link) {
            $outcome = $this->intake->take($link, 'pantauan', $blockedDomains, null, null, $page);
            $counts[match ($outcome) {
                IntakeOutcome::New => 'new',
                IntakeOutcome::Known => 'known',
                IntakeOutcome::Skipped => 'skipped',
                IntakeOutcome::Failed => 'failed',
            }]++;
        }

        return $this->finish($page, $counts, "{$counts['new']} baru, {$counts['known']} sudah ada, {$counts['skipped']} dilewati, {$counts['failed']} gagal dibaca.");
    }

    /**
     * @param  array{new: int, known: int, skipped: int, failed: int}  $counts
     * @return array{new: int, known: int, skipped: int, failed: int, message: string}
     */
    private function finish(WatchedPage $page, array $counts, string $message): array
    {
        $page->update(['last_checked_at' => now(), 'last_result' => $message]);

        return $counts + ['message' => $message];
    }
}
