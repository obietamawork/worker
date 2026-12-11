<?php

namespace App\Vacancies\Analysis;

use App\Ai\AiStopException;
use App\Models\ProfileSnapshot;
use App\Models\Vacancy;
use App\Models\VacancyRun;
use App\Settings\AiSettings;
use App\Vacancies\Searching\CostSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Proses analisis AI (rancangan Plan 5 4.2): massal untuk lowongan yang belum pernah dianalisis, atau satu
 * lowongan bila run membawa summary.vacancy_id. Tidak pernah berjalan sendiri; batas per proses dan per hari menahan biaya.
 */
final class AnalysisRunner
{
    public function __construct(
        private VacancyAnalyzer $analyzer,
        private ProfileDigest $digest,
        private CostSummary $costs,
    ) {}

    /**
     * Lowongan yang ikut analisis massal: terlihat, terbaca, dan belum pernah dianalisis. Analisis gagal tanpa
     * biaya (mis. koneksi putus) dicoba lagi; yang gagal berbiaya tidak, supaya tidak membayar kegagalan berulang.
     *
     * @return Builder<Vacancy>
     */
    public static function eligible(): Builder
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        return Vacancy::query()
            ->whereNull('hidden_reason')
            ->where(fn ($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', $today))
            ->where('read_status', 'ok')
            ->whereNotNull('ad_text')
            ->whereRaw("trim(ad_text, ' '||char(9)||char(10)||char(13)) != ''")
            ->where(fn ($q) => $q->whereDoesntHave('analysis')
                ->orWhereHas('analysis', fn ($a) => $a->where('status', 'gagal')->where('cost', '<=', 0)))
            // Lowongan yang belum pernah dianalisis didahulukan; coba ulang kegagalan gratis menunggu di belakang.
            ->orderByRaw('exists (select 1 from vacancy_analyses where vacancy_analyses.vacancy_id = vacancies.id)')
            ->orderByRaw('deadline is null')
            ->orderBy('deadline')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function run(VacancyRun $run): void
    {
        $vacancyId = is_array($run->summary) && is_int($run->summary['vacancy_id'] ?? null) ? $run->summary['vacancy_id'] : null;
        $run->update(['status' => 'running', 'started_at' => now()]);

        $summary = ['analyzed' => 0, 'failed' => 0, 'cost' => 0.0] + ($vacancyId === null ? [] : ['vacancy_id' => $vacancyId]);
        $settings = AiSettings::load();
        $profile = ProfileSnapshot::current();
        $digest = $profile === null ? null : $this->digest->from($profile);
        $remaining = min($settings->analysisPerRun, $settings->analysisPerDay - $this->costs->analysesToday());

        $blocked = match (true) {
            ! $settings->enabled => 'Mode AI belum dinyalakan di Pengaturan.',
            ! AiSettings::keyPresent() => 'API key OpenRouter belum diisi di web/.env.',
            $profile === null => 'Impor profil dulu di Pengaturan.',
            $digest === null => 'Profil belum memuat CV atau Bank Jawaban. Jalankan Impor ulang.',
            $remaining <= 0 => "Batas analisis hari ini sudah habis ({$settings->analysisPerDay}).",
            default => null,
        };
        if ($blocked !== null) {
            $this->finish($run, $summary, $blocked);

            return;
        }

        $vacancies = $this->pick($vacancyId, $remaining);
        if (is_string($vacancies)) {
            $this->finish($run, $summary, $vacancies);

            return;
        }

        $stopMessage = null;
        $errors = [];
        foreach ($vacancies as $vacancy) {
            try {
                $analysis = $this->analyzer->analyze($vacancy, $digest, $settings, $run->id);
            } catch (AiStopException $e) {
                $summary['cost'] += $e->cost;
                $stopMessage = $e->getMessage();
                break;
            }

            $summary['analyzed']++;
            $summary['cost'] += $analysis->cost;
            if ($analysis->status !== 'ok') {
                $summary['failed']++;
                $errors[] = (string) $analysis->error;
            }
        }

        $summary['cost'] = round($summary['cost'], 6);
        $failures = $errors === [] ? '' : ' ('.count($errors).' gagal: '.$errors[0].')';
        $this->finish($run, $summary, $stopMessage
            ?? "{$summary['analyzed']} lowongan dianalisis{$failures}, biaya US$".number_format($summary['cost'], 4, '.', '').'.');
    }

    /** @return Collection<int, Vacancy>|string daftar lowongan, atau pesan kalau tidak ada yang bisa dianalisis */
    private function pick(?int $vacancyId, int $remaining): Collection|string
    {
        if ($vacancyId !== null) {
            $vacancy = Vacancy::find($vacancyId);

            return match (true) {
                $vacancy === null => 'Lowongan tidak ditemukan.',
                trim((string) $vacancy->ad_text) === '' => 'Isi iklan belum terbaca, jadi tidak bisa dianalisis.',
                default => collect([$vacancy]),
            };
        }

        $vacancies = self::eligible()->limit($remaining)->get();

        return $vacancies->isEmpty() ? 'Tidak ada lowongan yang perlu dianalisis.' : $vacancies;
    }

    /** @param array<string, mixed> $summary */
    private function finish(VacancyRun $run, array $summary, string $message): void
    {
        $run->update(['status' => 'done', 'summary' => $summary, 'message' => mb_substr($message, 0, 255), 'finished_at' => now()]);
    }
}
