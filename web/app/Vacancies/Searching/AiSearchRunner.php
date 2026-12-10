<?php

namespace App\Vacancies\Searching;

use App\Ai\AiCallException;
use App\Ai\AiStopException;
use App\Ai\OpenRouterSearch;
use App\Models\AiCall;
use App\Models\SearchKeyword;
use App\Models\VacancyRun;
use App\Models\WatchedPage;
use App\Settings\AiSettings;
use App\Vacancies\Fetch\UrlNormalizer;
use App\Vacancies\IntakeOutcome;
use App\Vacancies\VacancyIntake;
use Carbon\CarbonImmutable;

/**
 * Mode AI (rancangan Plan 4 5.5): satu pencarian murah per kata kunci, hasilnya dibaca gratis lewat VacancyIntake.
 * URL yang pernah dilihat tidak dibuka lagi; batas per proses dan per hari menahan biaya.
 */
final class AiSearchRunner
{
    private const MAX_SUGGESTIONS = 10;

    public function __construct(
        private OpenRouterSearch $search,
        private KeywordPicker $picker,
        private CostSummary $costs,
        private VacancyIntake $intake,
    ) {}

    public function run(VacancyRun $run): void
    {
        $run->update(['status' => 'running', 'started_at' => now()]);

        $settings = AiSettings::load();
        $summary = ['queries' => 0, 'new' => 0, 'known' => 0, 'skipped' => 0, 'failed' => 0, 'cost' => 0.0, 'suggestions' => []];

        if (! $settings->enabled) {
            $this->finish($run, $summary, 'Mode AI belum dinyalakan di Pengaturan.');

            return;
        }
        if (! AiSettings::keyPresent()) {
            $this->finish($run, $summary, 'API key OpenRouter belum diisi di web/.env.');

            return;
        }

        $remaining = min($settings->perRun, $settings->perDay - $this->costs->callsToday());
        if ($remaining <= 0) {
            $this->finish($run, $summary, "Batas pencarian hari ini sudah habis ({$settings->perDay}).");

            return;
        }

        $keywords = $this->picker->pick($remaining, CarbonImmutable::now());
        if ($keywords->isEmpty()) {
            $this->finish($run, $summary, 'Semua kata kunci sudah dipakai dalam 3 hari terakhir.');

            return;
        }

        $newUrls = [];
        $stopMessage = null;
        $callErrors = [];
        foreach ($keywords as $keyword) {
            /** @var SearchKeyword $keyword */
            $keyword->update(['last_used_at' => now()]);
            $summary['queries']++;

            try {
                $result = $this->search->search($keyword->query, $settings);
            } catch (AiStopException|AiCallException $e) {
                $summary['cost'] += $e->cost;
                $this->record($run, $keyword->query, $settings, $e->cost, 0, 0, $e->getMessage());
                if ($e instanceof AiStopException) {
                    $stopMessage = $e->getMessage();
                    break;
                }

                $callErrors[] = $e->getMessage();

                continue;
            }

            $summary['cost'] += $result->cost;
            if ($result->searches === 0 && $result->results === []) {
                $callErrors[] = 'Model tidak menjalankan pencarian web.';
                $this->record($run, $keyword->query, $settings, $result->cost, 0, 0, end($callErrors));

                continue;
            }
            $this->record($run, $keyword->query, $settings, $result->cost, $result->searches, count($result->results), null);

            foreach ($result->results as $item) {
                $outcome = $this->intake->take($item['url'], 'ai', $settings->blockedDomains, $item['title'] ?: null, $item['snippet'] ?: null);
                $summary[$this->countKey($outcome)]++;
                if ($outcome === IntakeOutcome::New && ($url = UrlNormalizer::normalize($item['url'])) !== null) {
                    $newUrls[] = $url;
                }
            }
        }

        $summary['cost'] = round($summary['cost'], 6);
        $summary['suggestions'] = $this->suggestions($newUrls);

        $failures = $callErrors === [] ? '' : ' ('.count($callErrors).' gagal: '.$callErrors[0].')';
        $this->finish($run, $summary, $stopMessage
            ?? "{$summary['queries']} pencarian{$failures}, {$summary['new']} lowongan baru, biaya US$".number_format($summary['cost'], 4, '.', '').'.');
    }

    private function record(VacancyRun $run, string $query, AiSettings $settings, float $cost, int $searches, int $results, ?string $error): void
    {
        AiCall::create([
            'vacancy_run_id' => $run->id,
            'query' => $query,
            'engine' => $settings->engine,
            'model' => mb_substr($settings->model, 0, 100),
            'cost' => $cost,
            'searches' => $searches,
            'results' => $results,
            'status' => $error === null ? 'ok' : 'gagal',
            'error' => $error === null ? null : mb_substr($error, 0, 255),
        ]);
    }

    private function countKey(IntakeOutcome $outcome): string
    {
        return match ($outcome) {
            IntakeOutcome::New => 'new',
            IntakeOutcome::Known => 'known',
            IntakeOutcome::Skipped => 'skipped',
            IntakeOutcome::Failed => 'failed',
        };
    }

    /**
     * @param  list<string>  $urls
     * @return list<array{domain: string, url: string}>
     */
    private function suggestions(array $urls): array
    {
        $watched = WatchedPage::pluck('url')->map(fn (string $url) => $this->domain($url))->flip();

        $suggestions = [];
        foreach ($urls as $url) {
            $domain = $this->domain($url);
            if ($domain === '' || isset($watched[$domain]) || isset($suggestions[$domain])) {
                continue;
            }
            $suggestions[$domain] = ['domain' => $domain, 'url' => SuggestedWatchUrl::from($url)];
            if (count($suggestions) >= self::MAX_SUGGESTIONS) {
                break;
            }
        }

        return array_values($suggestions);
    }

    private function domain(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /** @param array<string, mixed> $summary */
    private function finish(VacancyRun $run, array $summary, string $message): void
    {
        $run->update(['status' => 'done', 'summary' => $summary, 'message' => mb_substr($message, 0, 255), 'finished_at' => now()]);
    }
}
